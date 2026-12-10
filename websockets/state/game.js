import {
    applyMove,
    createForcaState,
    generateBoard,
    getLegalMoves,
    getMaterial,
    getPositionKey,
    isTwentyMoveEndgame,
    updateForcaState,
    updateTwentyMoveCounts,
} from "../game/engine.js"

const games = new Map()
let currentGameID = 0

const TIME_CONTROLS = {
    none: { base: null, increment: 0 },
    blitz: { base: 5 * 60, increment: 0 },
    rapid: { base: 10 * 60, increment: 5 },
    classical: { base: 30 * 60, increment: 0 },
}

/**
 * Ranked games always use a clock and one of the Elo-rated formats. The
 * untimed control and the blitz tiebreak are casual/tournament only.
 */
export const RANKED_TIME_CONTROLS = ["blitz", "rapid", "classical"]

export const normalizeTimeControl = (value) => {
    return Object.hasOwn(TIME_CONTROLS, value) ? value : "rapid"
}

export const isRankedTimeControl = (value) => {
    return RANKED_TIME_CONTROLS.includes(value)
}

const otherColor = (color) => (color === "white" ? "black" : "white")

const publicUser = (user) => {
    if (!user) return null

    return {
        id: user.id,
        name: user.name,
        guest: Boolean(user.guest),
    }
}

const colorOf = (game, user) => {
    if (!user) return null

    if (game.white?.id === user.id) return "white"
    if (game.black?.id === user.id) return "black"

    return null
}

const isPlayer = (game, user) => colorOf(game, user) !== null

const startClock = (game) => {
    const config = TIME_CONTROLS[game.timeControl]

    if (!config.base) {
        game.timeLeft = null
        game.turnStartedAt = null
        return
    }

    game.timeLeft = { white: config.base, black: config.base }
    game.increment = config.increment
    game.turnStartedAt = Date.now()
}

const startGame = (game) => {
    game.status = "playing"
    game.startedAt = new Date().toISOString()
    game.turn = "white"
    game.board = generateBoard()
    game.winner = null
    game.result = null
    game.resultReason = null
    game.lastMove = null
    game.drawOffer = null
    game.moves = []
    game.twentyMoveCounts = { white: 0, black: 0 }
    game.forca = createForcaState(game.board)
    game.positionCounts = new Map([
        [getPositionKey(game.board, "white"), 1],
    ])
    startClock(game)
}

const finish = (game, winner, reason) => {
    game.status = "finished"
    game.winner = winner
    game.result = winner
    game.resultReason = reason
    game.finishedAt = new Date().toISOString()
    game.turnStartedAt = null
}

const finishDraw = (game, reason) => {
    game.status = "finished"
    game.winner = null
    game.result = "draw"
    game.resultReason = reason
    game.finishedAt = new Date().toISOString()
    game.turnStartedAt = null
}

export const createGame = ({ user, timeControl, isPublic, preferredColor, rated = false }) => {
    currentGameID++

    const color =
        preferredColor === "black" || preferredColor === "white"
            ? preferredColor
            : Math.random() < 0.5
              ? "white"
              : "black"

    const game = {
        id: currentGameID,
        dbGameID: null,
        status: "waiting",
        isPublic: Boolean(isPublic),
        rated: Boolean(rated),
        mode: rated ? "ranked" : "casual",
        timeControl: normalizeTimeControl(timeControl),
        player1: user,
        player2: null,
        white: color === "white" ? user : null,
        black: color === "black" ? user : null,
        creatorColor: color,
        board: generateBoard(),
        turn: "white",
        winner: null,
        result: null,
        resultReason: null,
        moves: [],
        lastMove: null,
        twentyMoveCounts: { white: 0, black: 0 },
        forca: null,
        positionCounts: new Map(),
        timeLeft: null,
        increment: 0,
        turnStartedAt: null,
        drawOffer: null,
        createdAt: new Date().toISOString(),
        startedAt: null,
        finishedAt: null,
        settled: false,
    }

    game.forca = createForcaState(game.board)
    game.positionCounts = new Map([
        [getPositionKey(game.board, "white"), 1],
    ])

    games.set(game.id, game)

    return game
}

export const getGame = (gameID) => games.get(Number(gameID))

export const getGames = () => [...games.values()]

export const getPlayingGames = () =>
    [...games.values()].filter((game) => game.status === "playing")

/**
 * A ranked queue is a waiting ranked table. Pairing players with the same
 * format is enough for the coursework scope; Laravel applies the Elo update
 * once the game is finished.
 */
export const findWaitingRankedGame = (timeControl, excludeUserID) => {
    return [...games.values()].find(
        (game) =>
            game.rated &&
            game.status === "waiting" &&
            game.timeControl === timeControl &&
            String(game.player1?.id ?? "") !== String(excludeUserID ?? ""),
    )
}

/**
 * Removes any ranked table the user left waiting, so an offline player cannot
 * be matched into a game they will never play.
 */
export const removeWaitingRankedGamesFor = (userID) => {
    let removed = false

    for (const game of [...games.values()]) {
        if (
            game.rated &&
            game.status === "waiting" &&
            String(game.player1?.id ?? "") === String(userID)
        ) {
            games.delete(game.id)
            removed = true
        }
    }

    return removed
}

export const joinGame = (gameID, user) => {
    const game = getGame(gameID)

    if (!game) {
        return { error: "game_not_found" }
    }

    if (game.rated && user?.guest) {
        return { error: "login_required" }
    }

    if (isPlayer(game, user)) {
        return { game, rejoined: true }
    }

    if (game.status !== "waiting") {
        return { error: "game_not_joinable" }
    }

    game.player2 = user

    if (game.white === null) {
        game.white = user
    } else if (game.black === null) {
        game.black = user
    }

    startGame(game)

    return { game, joined: true }
}

export const cancelGame = (gameID, user) => {
    const game = getGame(gameID)

    if (!game) {
        return { error: "game_not_found" }
    }

    if (game.player1?.id !== user?.id) {
        return { error: "not_a_player" }
    }

    if (game.status !== "waiting") {
        return { error: "game_not_cancellable" }
    }

    games.delete(game.id)

    return { game }
}

export const makeMove = (game, user, path) => {
    if (!game || game.status !== "playing") {
        return { error: "game_not_playing" }
    }

    const color = colorOf(game, user)

    if (color === null) {
        return { error: "not_a_player" }
    }

    if (game.turn !== color) {
        return { error: "not_your_turn" }
    }

    if (!Array.isArray(path) || path.length < 2) {
        return { error: "invalid_payload" }
    }

    const legalMove = getLegalMoves(game.board, color).find((candidate) => {
        return (
            candidate.path.length === path.length &&
            candidate.path.every((square, index) => {
                return (
                    square.row === path[index]?.row &&
                    square.col === path[index]?.col
                )
            })
        )
    })

    if (!legalMove) {
        return { error: "illegal_move" }
    }

    const movingPiece = game.board[legalMove.from.row][legalMove.from.col]
    const promoted =
        Boolean(movingPiece) &&
        !movingPiece.king &&
        ((color === "white" && legalMove.to.row === 0) ||
            (color === "black" && legalMove.to.row === 7))

    const nextBoard = applyMove(game.board, color, path)

    if (!nextBoard) {
        return { error: "illegal_move" }
    }

    if (game.timeLeft !== null) {
        const elapsed = (Date.now() - game.turnStartedAt) / 1000
        game.timeLeft[color] = Math.max(0, game.timeLeft[color] - elapsed)

        if (game.timeLeft[color] <= 0) {
            finish(game, otherColor(color), "timeout")

            return { game, finished: true }
        }

        game.timeLeft[color] += game.increment
    }

    game.twentyMoveCounts = updateTwentyMoveCounts(
        game.board,
        nextBoard,
        color,
        game.twentyMoveCounts,
    )

    game.forca = updateForcaState(nextBoard, color, game.forca)
    game.board = nextBoard
    game.lastMove = {
        color,
        from: legalMove.from,
        to: legalMove.to,
        path: legalMove.path,
        captured: legalMove.captured,
    }
    game.moves.push({
        number: game.moves.length + 1,
        color,
        path: legalMove.path,
        captured: legalMove.captured,
        promoted,
    })

    game.turn = otherColor(color)
    game.turnStartedAt = game.timeLeft !== null ? Date.now() : null

    const key = getPositionKey(game.board, game.turn)
    game.positionCounts.set(key, (game.positionCounts.get(key) ?? 0) + 1)

    const endReason = checkEnd(game)

    return { game, finished: endReason !== null, endReason }
}

const checkEnd = (game) => {
    const nextColor = game.turn

    if (getLegalMoves(game.board, nextColor).length === 0) {
        const material = getMaterial(game.board)[nextColor]
        finish(
            game,
            otherColor(nextColor),
            material.pawns + material.kings === 0 ? "capture_all" : "blocked",
        )

        return game.resultReason
    }

    if (game.forca.active && game.forca.moves >= 12) {
        finishDraw(game, "forca")

        return game.resultReason
    }

    const key = getPositionKey(game.board, nextColor)

    if ((game.positionCounts.get(key) ?? 0) >= 3) {
        finishDraw(game, "threefold_repetition")

        return game.resultReason
    }

    if (
        isTwentyMoveEndgame(game.board) &&
        game.twentyMoveCounts.white >= 20 &&
        game.twentyMoveCounts.black >= 20
    ) {
        finishDraw(game, "twenty_moves")

        return game.resultReason
    }

    return null
}

export const resign = (game, user) => {
    if (!game || game.status !== "playing") {
        return { error: "game_not_playing" }
    }

    const color = colorOf(game, user)

    if (color === null) {
        return { error: "not_a_player" }
    }

    finish(game, otherColor(color), "resign")

    return { game, finished: true }
}

export const offerDraw = (game, user) => {
    if (!game || game.status !== "playing") {
        return { error: "game_not_playing" }
    }

    if (!isPlayer(game, user)) {
        return { error: "not_a_player" }
    }

    game.drawOffer = user.id

    return { game }
}

export const respondDraw = (game, user, accept) => {
    if (!game || game.status !== "playing") {
        return { error: "game_not_playing" }
    }

    if (!isPlayer(game, user)) {
        return { error: "not_a_player" }
    }

    if (game.drawOffer === null || game.drawOffer === user.id) {
        return { error: "no_draw_offer" }
    }

    game.drawOffer = null

    if (accept) {
        finishDraw(game, "agreement")

        return { game, finished: true }
    }

    return { game, declined: true }
}

/**
 * Advances server-side clocks. Called once per second by the WebSocket server.
 * Returns the games that changed so the caller can emit updates.
 */
export const tickClocks = () => {
    const finished = []
    const now = Date.now()

    for (const game of games.values()) {
        if (game.status !== "playing" || game.timeLeft === null) continue

        const remaining =
            game.timeLeft[game.turn] - (now - game.turnStartedAt) / 1000

        if (remaining > 0) continue

        game.timeLeft[game.turn] = 0
        finish(game, otherColor(game.turn), "timeout")
        finished.push(game)
    }

    return finished
}

export const serializeGame = (game) => {
    return {
        id: game.id,
        status: game.status,
        timeControl: game.timeControl,
        isPublic: game.isPublic,
        rated: game.rated,
        mode: game.mode,
        players: {
            white: publicUser(game.white),
            black: publicUser(game.black),
        },
        board: game.board,
        turn: game.turn,
        winner: game.winner,
        result: game.result,
        resultReason: game.resultReason,
        moves: game.moves.length,
        lastMove: game.lastMove,
        timeLeft: game.timeLeft,
        increment: game.increment,
        turnStartedAt: game.turnStartedAt,
        drawOffer: game.drawOffer,
        createdAt: game.createdAt,
        startedAt: game.startedAt,
        finishedAt: game.finishedAt,
    }
}

export const serializeLobbyGame = (game) => {
    return {
        id: game.id,
        status: game.status,
        timeControl: game.timeControl,
        isPublic: game.isPublic,
        rated: game.rated,
        mode: game.mode,
        players: {
            white: publicUser(game.white),
            black: publicUser(game.black),
        },
        creatorID: game.player1?.id ?? null,
        creatorColor: game.creatorColor,
        moves: game.moves.length,
        hasClock: game.timeLeft !== null,
        createdAt: game.createdAt,
    }
}

export const serializeLobby = () => {
    return [...games.values()]
        .filter((game) => game.isPublic && game.status !== "finished")
        .map(serializeLobbyGame)
        .sort((a, b) => b.id - a.id)
}

export const removeGame = (gameID) => {
    games.delete(Number(gameID))
}

export const colorOfUser = colorOf
