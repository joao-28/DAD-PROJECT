import { getUser } from "../state/connection.js"
import {
    cancelGame,
    colorOfUser,
    createGame,
    getGame,
    joinGame,
    makeMove,
    offerDraw,
    removeGame,
    resign,
    respondDraw,
    serializeGame,
    serializeLobby,
    tickClocks,
    getGames,
} from "../state/game.js"
import {
    registerRemoteGame,
    persistFinishedGame,
} from '../services/persistence.js'

const room = (gameID) => `game-${gameID}`

const emitLobby = (io) => {
    io.emit("games", serializeLobby())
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

const settle = async (io, game) => {
    if (game.status !== 'finished') {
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


const readGameID = (payload) => {
    if (payload === null || payload === undefined) {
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
            isPublic: payload.isPublic !== false,
            preferredColor: payload.preferredColor,
        })

        socket.join(room(game.id))
        console.log(`[Game] ${user.name} created casual game ${game.id}`)

        emitLobby(io)
        emitGame(io, game)

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id })
        }
    })

    socket.on("get-games", () => {
        socket.emit("games", serializeLobby())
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
            fail(socket, ack, result.error, "Não foi possível entrar na partida.")

            return
        }

        const game = result.game

        socket.join(room(game.id))

        if (result.joined) {
            console.log(`[Game] ${user.name} joined casual game ${game.id}`)
            registerRemoteGame(game).catch((error) => {
            console.error(
            `[Persistence] Game ${game.id}: ${error.message}`,
            )
        })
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

        socket.leave(room(gameID))
        removeGame(gameID)
        emitLobby(io)

        if (typeof ack === "function") {
            ack({ ok: true })
        }
    })

    socket.on("leave-game", (payload, ack) => {
        const gameID = readGameID(payload)

        if (gameID !== null) {
            socket.leave(room(gameID))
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

        socket.join(room(game.id))
        socket.emit("game-change", serializeGame(game))

        if (typeof ack === "function") {
            ack({ ok: true, gameId: game.id })
        }
    })

    socket.on("make-move", (payload = {}, ack) => {
        const user = getUser(socket.id)
        const game = getGame(readGameID(payload))

        if (!game) {
            fail(socket, ack, "game_not_found", "Partida não encontrada.")

            return
        }

        const result = makeMove(game, user, payload.path)

        if (result.error) {
            fail(socket, ack, result.error, "Jogada inválida.")

            return
        }

        emitGame(io, game)

        if (result.finished) {
            console.log(
                `[Game] Casual game ${game.id} finished: ${game.result} (${game.resultReason})`,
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
 * Called once per second by the server to enforce time controls.
 */
export const handleClockTick = (io) => {
    const finished = tickClocks()

    for (const game of finished) {
        console.log(
            `[Game] Casual game ${game.id} timed out: ` +
            `${game.result} (${game.resultReason})`,
        )

        emitGame(io, game)
        settle(io, game)
    }

    if (finished.length > 0) {
        emitLobby(io)
    }

    for (const game of getGames()) {
        if (game.status === 'finished' && !game.settled) {
            settle(io, game)
        }
    }
}