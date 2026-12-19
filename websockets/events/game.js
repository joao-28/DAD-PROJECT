import { getUser } from "../state/connection.js"
import {
    addChatMessage,
    canAccessRatingWindow,
    cancelGame,
    chatHistoryFor,
    claimAbandonedGame,
    colorOfUser,
    createGame,
    findActiveGameForUser,
    findWaitingRankedGame,
    getGame,
    getGames,
    isRankedTimeControl,
    joinGame,
    joinGameByCode,
    makeMove,
    normalizeTimeControl,
    offerDraw,
    removeGame,
    resign,
    respondDraw,
    revertJoin,
    serializeGame,
    serializeLobby,
    tickAbandonment,
    tickClocks,
} from "../state/game.js"
import {
    registerRemoteGame,
    persistFinishedGame,
} from '../services/persistence.js'
import { appendRemoteMove, getRemoteGame } from "../services/api.js"
import { config } from "../config.js"

const room = (gameID) => `game-${gameID}`
const playersChatRoom = (gameID) => `game-${gameID}-players`
const spectatorsChatRoom = (gameID) => `game-${gameID}-spectators`

const joinPlayerChat = (socket, gameID) => {
    socket.join(playersChatRoom(gameID))
    socket.leave(spectatorsChatRoom(gameID))
}

const joinSpectatorChat = (socket, gameID) => {
    socket.join(spectatorsChatRoom(gameID))
    socket.leave(playersChatRoom(gameID))
}

const leaveGameRooms = (socket, gameID) => {
    socket.leave(room(gameID))
    socket.leave(playersChatRoom(gameID))
    socket.leave(spectatorsChatRoom(gameID))
}

// Every socket receives its own lobby view: rating-window tables are hidden
// from guests and from registered players outside the allowed range.
const emitLobby = (io) => {
    for (const client of io.sockets.sockets.values()) {
        client.emit("games", serializeLobby(getUser(client.id)))
    }
}

const emitGame = (io, game) => {
    io.to(room(game.id)).emit("game-change", serializeGame(game))
}

const fail = (socket, ack, code, message) => {
    socket.emit("game-error", { code, message })

    if (typeof ack === "function") {
        ack({ ok: false, error: code })
    }
}

const isFinishedStatus = (status) =>
    status === "finished" || status === "aborted"

const joinErrorMessage = (error) => {
    if (error === "private_game") {
        return "Esta sala é privada. Entra com o código da sala."
    }

    if (error === "outside_rating_window") {
        return "O teu rating está fora da janela de rating desta sala."
    }

    if (error === "login_required") {
        return "Esta sala tem restrição de rating e só está disponível para jogadores autenticados dentro da janela."
    }

    return "Não foi possível entrar na partida."
}

const settle = async (io, game) => {
    if (!isFinishedStatus(game.status)) {
        return
    }

    if (!game.resultAnnounced) {
        game.resultAnnounced = true
        io.to(room(game.id)).emit('game-over', serializeGame(game))
    }

    if (await persistFinishedGame(game)) {
        emitGame(io, game)
    }
}

/**
 * Creates the database row in the background. Only games between two
 * registered players are persisted; guest games stay in memory.
 */


/**
 * Casual games persist in the background; a persistence error must not block
 * the match already running in memory.
 */
const registerRemoteGameInBackground = (game) => {
    registerRemoteGame(game).catch((error) => {
        console.error(error.message)
        game.registration = null
        game.dbGameID = null
    })
}

/**
 * Persists the move that was just applied. It waits for the game row to exist
 * first so the database never receives a move without its game.
 */
const persistMove = async (game, user) => {
    const move = game.moves.at(-1)

    if (!move) {
        return
    }

    try {
        if (game.registration) {
            await game.registration
        }

        await appendRemoteMove({
            gameID: game.dbGameID,
            playerID: user?.id,
            number: move.number,
            path: move.path,
            captured: move.captured,
            promoted: move.promoted,
        })
    } catch (error) {
        console.error(
            `[Persistence] Game ${game.id}: ${error.message}`,
        )
    }
}

const readGameID = (payload) => {    if (payload === null || payload === undefined) {
        return null
    }

    if (typeof payload === "object") {
        return Number(payload.gameId ?? payload.id ?? null)
    }

    return Number(payload)
}

export const handleGameEvents = (io, socket) => {
    socket.on("create-game", (payload = {}, ack) => {
        const user = getUser(socket.id)

        if (!user) {
            fail(
                socket,
                ack,
                "not_authenticated",
                "Entra no lobby antes de criar uma partida.",
            )

            return
        }

        const game = createGame({
            user,
            timeControl: payload.timeControl,
            isPublic: payload.isPublic !== false && payload.private !== true,
            preferredColor: payload.preferredColor,
            ratingWindow: payload.ratingWindow ?? null,
            privateTable: payload.private === true,
        })

        socket.join(room(game.id))
        joinPlayerChat(socket, game.id)
        console.log(`[Game] ${user.name} created ${game.mode} game ${game.id}`)

        emitLobby(io)
        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id, joinCode: game.joinCode })
        }
    })

    socket.on("get-games", () => {
        socket.emit("games", serializeLobby(getUser(socket.id)))
    })

    /**
     * Ranked queue. A registered player either pairs with a waiting ranked
     * table of the same format or creates one and waits for the next player.
     */
    socket.on("find-ranked-game", async (payload = {}, ack) => {
        const user = getUser(socket.id)

        if (!user) {
            fail(
                socket,
                ack,
                "not_authenticated",
                "Entra no lobby antes de procurar uma partida ranked.",
            )

            return
        }

        if (user.guest) {
            fail(socket, ack, "login_required", "O ranked exige uma conta registada.")

            return
        }

        const timeControl = normalizeTimeControl(payload.timeControl)

        if (!isRankedTimeControl(timeControl)) {
            fail(socket, ack, "invalid_time_control", "Formato ranked inválido.")

            return
        }

        const candidate = findWaitingRankedGame(timeControl, user.id, user)
        let game = null
        let matched = false

        if (candidate) {
            const result = joinGame(candidate.id, user)

            if (result.error) {
                fail(socket, ack, result.error, "Não foi possível entrar na fila ranked.")

                return
            }

            game = result.game
            matched = true
        } else {
            game = createGame({
                user,
                timeControl,
                isPublic: true,
                preferredColor: "random",
                rated: true,
            })
        }

        if (matched) {
            // Ranked games charge both players in Laravel, so only start the
            // match once the remote game was created successfully.
            try {
                await registerRemoteGame(game)
            } catch (error) {
                revertJoin(game, user)
                fail(
                    socket,
                    ack,
                    error.code === "insufficient_funds"
                        ? "insufficient_funds"
                        : "registration_failed",
                    error.message,
                )
                emitLobby(io)

                return
            }

            console.log(`[Ranked] ${user.name} matched into game ${game.id}`)
        } else {
            console.log(`[Ranked] ${user.name} queued in game ${game.id}`)
        }

        socket.join(room(game.id))
        joinPlayerChat(socket, game.id)

        emitLobby(io)
        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id, matched })
        }
    })

    socket.on("get-my-game", (payload, ack) => {
        if (typeof ack !== "function") return

        const user = getUser(socket.id)
        const game = findActiveGameForUser(user)

        if (!game) {
            ack({ gameId: null })
            return
        }

        const opponent = colorOfUser(game, user) === "white" ? game.black : game.white

        ack({
            gameId: game.id,
            status: game.status,
            opponent: opponent?.name ?? null,
        })
    })

    socket.on("join-tournament-game", async (payload = {}, ack) => {
        const user = getUser(socket.id)

        if (!user || user.guest) {
            fail(socket, ack, "login_required", "Tens de iniciar sessão.")
            return
        }

        const matchID = Number(payload.gameId) // the number in the database
        const record = await getRemoteGame(matchID)

        if (!record?.tournament || record.status !== "pending") {
            fail(socket, ack, "game_not_available", "Partida indisponível.")
            return
        }

        const whiteID = String(record.white_player?.id)
        const blackID = String(record.black_player?.id)

        if (user.id !== whiteID && user.id !== blackID) {
            fail(socket, ack, "not_a_player", "Não jogas nesta partida.")
            return
        }

        let game = getGames().find(
            (g) =>
                g.dbGameID === matchID &&
                g.status !== "finished" &&
                g.status !== "aborted",
        )

        if (!game) {
            // First player: open the table and wait
            game = createGame({
                user,
                timeControl: record.time_control,
                isPublic: false,
                preferredColor: user.id === whiteID ? "white" : "black",
            })
            game.mode = "tournament"
            game.allowedIDs = [whiteID, blackID]
            game.dbGameID = matchID
            game.registration = Promise.resolve(matchID) // the row already exists
        } else {
            // Second player: the game starts and can be watched
            const result = joinGame(game.id, user)

            if (result.error) {
                fail(socket, ack, result.error, "Não foi possível entrar na partida.")
                return
            }

            if (result.joined) {
                game.isPublic = true
                emitLobby(io)
            }
        }

        socket.join(room(game.id))
        joinPlayerChat(socket, game.id)
        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id })
        }
    })

    socket.on("join-game", async (payload, ack) => {
        const user = getUser(socket.id)
        const gameID = readGameID(payload)

        if (!user) {
            fail(
                socket,
                ack,
                "not_authenticated",
                "Entra no lobby antes de entrar numa partida.",
            )

            return
        }

        const result = joinGame(gameID, user)

        if (result.error) {
            fail(
                socket,
                ack,
                result.error,
                joinErrorMessage(result.error),
            )

            return
        }

        const game = result.game

        if (result.joined && game.rated) {
            // Ranked joins charge both players in Laravel; revert the table if
            // the charge or the registration fails.
            try {
                await registerRemoteGame(game)
            } catch (error) {
                revertJoin(game, user)
                fail(
                    socket,
                    ack,
                    error.code === "insufficient_funds"
                        ? "insufficient_funds"
                        : "registration_failed",
                    error.message,
                )
                emitLobby(io)

                return
            }
        }

        socket.join(room(game.id))
        joinPlayerChat(socket, game.id)

        if (result.joined) {
            console.log(`[Game] ${user.name} joined ${game.mode} game ${game.id}`)

            if (!game.rated) {
                registerRemoteGameInBackground(game)
            }

            emitLobby(io)
        }

        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id })
        }
    })

    socket.on("join-by-code", (payload = {}, ack) => {
        const user = getUser(socket.id)

        if (!user) {
            fail(
                socket,
                ack,
                "not_authenticated",
                "Entra no lobby antes de entrar numa partida.",
            )

            return
        }

        const result = joinGameByCode(payload.code, user)

        if (result.error) {
            fail(
                socket,
                ack,
                result.error,
                result.error === "code_not_found"
                    ? "Não há nenhuma sala privada com esse código."
                    : joinErrorMessage(result.error),
            )

            return
        }

        const game = result.game

        socket.join(room(game.id))
        joinPlayerChat(socket, game.id)

        if (result.joined) {
            console.log(`[Game] ${user.name} joined private game ${game.id}`)
            registerRemoteGameInBackground(game)
            emitLobby(io)
        }

        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id })
        }
    })

    socket.on("cancel-game", (payload, ack) => {
        const user = getUser(socket.id)
        const gameID = readGameID(payload)
        const result = cancelGame(gameID, user)

        if (result.error) {
            fail(socket, ack, result.error, "Não foi possível cancelar a partida.")

            return
        }

        if (gameID !== null) {
            leaveGameRooms(socket, gameID)
        }
        removeGame(gameID)
        emitLobby(io)

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("leave-game", (payload, ack) => {
        const gameID = readGameID(payload)
        const game = getGame(gameID)
        const user = getUser(socket.id)

        // A ranked waiting table only exists for matchmaking: if its creator
        // leaves the queue, drop it so nobody starts a game against a ghost.
        if (
            game &&
            game.rated &&
            game.status === "waiting" &&
            game.player1?.id === user?.id
        ) {
            removeGame(game.id)
            emitLobby(io)
        }

        if (gameID !== null) {
            leaveGameRooms(socket, gameID)
        }

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("spectate", (payload, ack) => {
        const gameID = readGameID(payload)
        const game = getGame(gameID)

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const user = getUser(socket.id)

        if (!game.isPublic && colorOfUser(game, user) === null) {
            fail(socket, ack, "game_not_public", "Esta partida é privada.")

            return
        }

        if (!canAccessRatingWindow(game, user)) {
            fail(
                socket,
                ack,
                !user || user.guest ? "login_required" : "outside_rating_window",
                !user || user.guest
                    ? "Esta partida tem restrição de rating e exige uma conta autenticada dentro da janela."
                    : "O teu rating está fora da janela de rating desta partida.",
            )

            return
        }

        socket.join(room(game.id))

        if (colorOfUser(game, user) !== null) {
            joinPlayerChat(socket, game.id)
        } else {
            joinSpectatorChat(socket, game.id)
        }

        socket.emit("game-change", serializeGame(game))

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id })
        }
    })

    socket.on("get-chat", (payload, ack) => {
        if (typeof ack !== "function") return

        const gameID = readGameID(payload)
        const game = getGame(gameID)
        const user = getUser(socket.id)

        if (!game) {
            ack({ ok: false, error: "game_not_found", message: "Partida não encontrada." })
            return
        }

        if (!user) {
            ack({ ok: false, error: "not_authenticated", message: "Entra na partida para ver o chat." })
            return
        }

        const history = chatHistoryFor(game, user)

        if (history.error) {
            ack({ ok: false, error: history.error, message: "Esta partida é privada." })
            return
        }

        ack({ ok: true, ...history })
    })

    let lastChatAt = 0

    socket.on("chat-message", (payload = {}, ack) => {
        const user = getUser(socket.id)
        const gameID = readGameID(payload)
        const game = getGame(gameID)

        if (!game) {
            const failure = { ok: false, error: "game_not_found", message: "Partida não encontrada." }
            if (typeof ack === "function") ack(failure)
            return
        }

        if (!user) {
            const failure = { ok: false, error: "not_authenticated", message: "Entra na partida para conversar." }
            if (typeof ack === "function") ack(failure)
            return
        }

        if (!socket.rooms.has(room(game.id))) {
            const failure = { ok: false, error: "not_in_game", message: "Entra na partida para conversar." }
            if (typeof ack === "function") ack(failure)
            return
        }

        const now = Date.now()
        if (now - lastChatAt < 300) {
            const failure = { ok: false, error: "rate_limited", message: "Espera um momento antes de enviar outra mensagem." }
            if (typeof ack === "function") ack(failure)
            return
        }

        const result = addChatMessage(game, user, payload.message)

        if (result.error) {
            const messages = {
                login_required: "Entra na tua conta para conversar no chat.",
                empty_message: "Escreve uma mensagem antes de enviar.",
                message_too_long: "A mensagem é demasiado longa.",
                game_not_public: "Esta partida é privada.",
            }
            const failure = {
                ok: false,
                error: result.error,
                message: messages[result.error] ?? "Não foi possível enviar a mensagem.",
            }
            if (typeof ack === "function") ack(failure)
            return
        }

        lastChatAt = now
        const targetRoom =
            result.channel === "players"
                ? playersChatRoom(game.id)
                : spectatorsChatRoom(game.id)

        io.to(targetRoom).emit("chat-message", result.message)

        if (typeof ack === "function") {
            ack({ ok: true, message: result.message })
        }
    })

    socket.on("make-move", async (payload = {}, ack) => {
        const user = getUser(socket.id)
        const game = getGame(readGameID(payload))

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const movesBefore = game.moves.length
        const result = makeMove(game, user, payload.path)

        if (result.error) {
            fail(socket, ack, result.error, "Jogada inválida.")

            return
        }

        emitGame(io, game)

        // Store the move before settling a finished game, so the final move is
        // part of the replay.
        if (game.moves.length > movesBefore) {
            await persistMove(game, user)
        }

        if (result.finished) {
            console.log(
                `[Game] ${game.mode} game ${game.id} finished: ${game.result} (${game.resultReason})`,
            )
            settle(io, game)
            emitLobby(io)
        }

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("resign", (payload, ack) => {
        const user = getUser(socket.id)
        const game = getGame(readGameID(payload))

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const result = resign(game, user)

        if (result.error) {
            fail(socket, ack, result.error, "Não foi possível desistir.")

            return
        }

        emitGame(io, game)
        settle(io, game)
        emitLobby(io)

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("claim-victory", (payload, ack) => {
        const user = getUser(socket.id)
        const game = getGame(readGameID(payload))

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const result = claimAbandonedGame(game, user)

        if (result.error) {
            fail(
                socket,
                ack,
                result.error,
                result.error === "no_abandonment"
                    ? "O adversário ainda não abandonou a partida."
                    : "Não foi possível reclamar a vitória.",
            )

            return
        }

        emitGame(io, game)
        settle(io, game)
        emitLobby(io)

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("offer-draw", (payload, ack) => {
        const user = getUser(socket.id)
        const game = getGame(readGameID(payload))

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const result = offerDraw(game, user)

        if (result.error) {
            fail(socket, ack, result.error, "Não foi possível propor empate.")

            return
        }

        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("respond-draw", (payload = {}, ack) => {
        const user = getUser(socket.id)
        const game = getGame(readGameID(payload))

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const result = respondDraw(game, user, Boolean(payload.accept))

        if (result.error) {
            fail(socket, ack, result.error, "Não foi possível responder ao empate.")

            return
        }

        emitGame(io, game)

        if (result.finished) {
            settle(io, game)
            emitLobby(io)
        }

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })
}

/**
 * Called once per second by the server to enforce time controls and to turn
 * expired reconnect windows into an abandonment the opponent can claim.
 */
export const handleClockTick = (io) => {
    const { aborted, finished } = tickClocks()

    for (const game of finished) {
        console.log(
            `[Game] ${game.mode} game ${game.id} timed out: ${game.result} (${game.resultReason})`,
        )

        emitGame(io, game)
        settle(io, game)
    }

    for (const game of aborted) {
        console.log(
            `[Game] ${game.mode} game ${game.id} aborted: ${game.resultReason}`,
        )

        emitGame(io, game)
        settle(io, game)
    }

    const abandoned = tickAbandonment(config.abandonGraceSeconds)

    for (const game of abandoned) {
        console.log(
            `[Game] ${game.mode} game ${game.id}: ${game.abandoned.color} abandoned`,
        )
        emitGame(io, game)
    }

    if (
        finished.length > 0 ||
        aborted.length > 0 ||
        abandoned.length > 0
    ) {
        emitLobby(io)
    }

    for (const game of getGames()) {
        if (isFinishedStatus(game.status) && !game.settled) {
            settle(io, game)
        }
    }
}