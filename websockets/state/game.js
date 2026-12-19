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

// Matchmaking starts with a tight window and widens while a player waits, so
// small populations still find games without pairing wildly different ratings.
const RANKED_WINDOW_BASE = 100
const RANKED_WINDOW_PROVISIONAL = 200
const RANKED_WINDOW_STEP = 50
const RANKED_WINDOW_STEP_SECONDS = 10
const RANKED_WINDOW_MAX = 800

const JOIN_CODE_ALPHABET = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789"

// A player always has a few free seconds to make the first move, like Lichess:
// the clock only starts counting after that move (or when the grace expires).
export const FIRST_MOVE_GRACE_SECONDS = 10

// Guests have no persisted Elo. A neutral value keeps serialized creator
// ratings stable, but guests are never allowed into rating-window tables.
export const GUEST_RATING = 1000

// In-game chat is kept in memory alongside the live game and capped so a long
// match never grows without bound.
export const CHAT_MAX_MESSAGES = 100
export const CHAT_MAX_LENGTH = 300
let currentChatMessageID = 0

export const normalizeTimeControl = (value) => {
    return Object.hasOwn(TIME_CONTROLS, value) ? value : "rapid"
}

export const isRankedTimeControl = (value) => {
    return RANKED_TIME_CONTROLS.includes(value)
}

/**
 * Casual games can still compare ratings even when they are not Elo-rated.
 * Untimed and tournament-only formats fall back to Rapid.
 */
export const ratingFormatFor = (timeControl) => {
    return isRankedTimeControl(timeControl) ? timeControl : "rapid"
}

export const ratingForUser = (user, timeControl) => {
    const value = user?.ratings?.[ratingFormatFor(timeControl)]?.rating

    if (value !== null && value !== undefined && value !== "") {
        const rating = Number(value)

        if (Number.isFinite(rating)) {
            return rating
        }
    }

    return user?.guest ? GUEST_RATING : null
}

const isProvisionalUser = (user, timeControl) => {
    return Boolean(user?.ratings?.[ratingFormatFor(timeControl)]?.is_provisional)
}

/**
 * Width of the acceptable rating difference for a waiting ranked table.
 * Provisional players get a wider start so they can calibrate.
 */
export const rankedWindowFor = (isProvisional, waitedSeconds = 0) => {
    const base = isProvisional ? RANKED_WINDOW_PROVISIONAL : RANKED_WINDOW_BASE
    const growth =
        Math.floor(Math.max(0, waitedSeconds) / RANKED_WINDOW_STEP_SECONDS) *
        RANKED_WINDOW_STEP

    return Math.min(base + growth, RANKED_WINDOW_MAX)
}

const generateJoinCode = () => {
    for (let attempt = 0; attempt < 20; attempt++) {
        let code = ""

        for (let index = 0; index < 6; index++) {
            code += JOIN_CODE_ALPHABET[
                Math.floor(Math.random() * JOIN_CODE_ALPHABET.length)
            ]
        }

        const taken = [...games.values()].some((game) => game.joinCode === code)

        if (!taken) {
            return code
        }
    }

    return `T${Date.now().toString(36).toUpperCase().slice(-5)}`
}

const otherColor = (color) => (color === "white" ? "black" : "white")

const publicUser = (user) => {
    if (!user) return null

    return {
        id: user.id,
        name: user.name,
        guest: Boolean(user.guest),
        photo_url: user.photo_url ?? null,
    }
}

const colorOf = (game, user) => {
    if (!user) return null

    if (game.white?.id === user.id) return "white"
    if (game.black?.id === user.id) return "black"

    return null
}

const isPlayer = (game, user) => colorOf(game, user) !== null

/**
 * Rated tables are open to every registered player, but a casual table with a
 * rating window is only visible/joinable/spectatable by registered players
 * inside that window. Guests never pass a rating-window restriction.
 */
export const canAccessRatingWindow = (game, user) => {
    if (game.ratingWindow === null || game.ratingWindow === undefined) {
        return true
    }

    if (isPlayer(game, user)) {
        return true
    }

    if (!user || user.guest) {
        return false
    }

    const myRating = ratingForUser(user, game.timeControl)
    const creatorRating = game.creatorRating

    if (
        myRating === null ||
        creatorRating === null ||
        creatorRating === undefined
    ) {
        return false
    }

    return Math.abs(myRating - creatorRating) <= game.ratingWindow
}

const startClock = (game) => {
    const config = TIME_CONTROLS[game.timeControl]

    if (!config.base) {
        game.timeLeft = null
        game.increment = 0
        game.turnStartedAt = null
        game.firstMoveDeadline = null
        return
    }

    game.timeLeft = { white: config.base, black: config.base }
    game.increment = config.increment
    // The clock is frozen until the first move is played.
    game.turnStartedAt = null
    game.firstMoveDeadline = Date.now() + FIRST_MOVE_GRACE_SECONDS * 1000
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
    game.disconnected = { white: null, black: null }
    game.abandoned = null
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
    game.firstMoveDeadline = null
}

const finishDraw = (game, reason) => {
    game.status = "finished"
    game.winner = null
    game.result = "draw"
    game.resultReason = reason
    game.finishedAt = new Date().toISOString()
    game.turnStartedAt = null
    game.firstMoveDeadline = null
}

export const createGame = ({
    user,
    timeControl,
    isPublic,
    preferredColor,
    rated = false,
    ratingWindow = null,
    privateTable = false,
}) => {
    currentGameID++

    const color =
        preferredColor === "black" || preferredColor === "white"
            ? preferredColor
            : Math.random() < 0.5
              ? "white"
              : "black"

    const normalizedTimeControl = normalizeTimeControl(timeControl)
    const parsedWindow =
        ratingWindow !== null &&
        ratingWindow !== undefined &&
        String(ratingWindow).trim() !== "" &&
        Number.isFinite(Number(ratingWindow))
            ? Math.max(0, Number(ratingWindow))
            : null
    // Guests cannot restrict a table by rating: rating windows are reserved
    // for registered players.
    const normalizedWindow = user?.guest ? null : parsedWindow
    const game = {
        id: currentGameID,
        dbGameID: null,
        status: "waiting",
        isPublic: Boolean(isPublic),
        private: Boolean(privateTable),
        joinCode: privateTable ? generateJoinCode() : null,
        rated: Boolean(rated),
        mode: rated ? "ranked" : "casual",
        timeControl: normalizedTimeControl,
        ratingWindow: rated ? null : normalizedWindow,
        creatorRating: ratingForUser(user, normalizedTimeControl),
        creatorProvisional: isProvisionalUser(user, normalizedTimeControl),
        queuedAt: Date.now(),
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
        firstMoveDeadline: null,
        drawOffer: null,
        disconnected: { white: null, black: null },
        abandoned: null,
        createdAt: new Date().toISOString(),
        startedAt: null,
        finishedAt: null,
        settled: false,
        chat: {
            players: [],
            spectators: [],
        },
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
 * The game a player should be offered to return to: an active match first,
 * otherwise a table still waiting for an opponent.
 */
export const findActiveGameForUser = (user) => {
    if (!user?.id) {
        return undefined
    }

    const mine = [...games.values()].filter(
        (game) =>
            (game.status === "playing" || game.status === "waiting") &&
            colorOf(game, user) !== null,
    )

    return (
        mine.find((game) => game.status === "playing") ??
        mine.find((game) => game.status === "waiting")
    )
}

const chatChannelFor = (game, user) => {
    if (isPlayer(game, user)) {
        return "players"
    }

    if (!game.isPublic) {
        return null
    }

    return "spectators"
}

/**
 * Adds a chat message for the players' private room or the spectators' room.
 * Only registered users can write; guests may still read the spectator chat.
 */
export const addChatMessage = (game, user, text) => {
    if (!game) {
        return { error: "game_not_found" }
    }

    if (!user) {
        return { error: "not_authenticated" }
    }

    if (user.guest) {
        return { error: "login_required" }
    }

    const channel = chatChannelFor(game, user)

    if (channel === null) {
        return { error: "game_not_public" }
    }

    const message = String(text ?? "").trim()

    if (message.length === 0) {
        return { error: "empty_message" }
    }

    if (message.length > CHAT_MAX_LENGTH) {
        return { error: "message_too_long" }
    }

    if (!game.chat) {
        game.chat = { players: [], spectators: [] }
    }

    const record = {
        id: ++currentChatMessageID,
        gameId: game.id,
        channel,
        user: publicUser(user),
        message,
        sentAt: new Date().toISOString(),
    }

    const history = game.chat[channel]
    history.push(record)

    if (history.length > CHAT_MAX_MESSAGES) {
        history.splice(0, history.length - CHAT_MAX_MESSAGES)
    }

    return { channel, message: record }
}

/**
 * Returns only the room history this user is allowed to see: players never
 * see their private room mixed with the spectators' chat and vice versa.
 */
export const chatHistoryFor = (game, user) => {
    const channel = chatChannelFor(game, user)

    if (channel === null) {
        return { error: "game_not_public" }
    }

    return {
        channel,
        messages: [...(game.chat?.[channel] ?? [])],
    }
}

/**
 * A ranked queue is a waiting ranked table. Pairing considers the format and
 * the rating: the waiting player's window widens the longer they wait, and a
 * provisional player starts with a wider window. When ratings are unknown
 * (e.g. unit tests or a fresh row) the format is enough.
 */
export const findWaitingRankedGame = (timeControl, excludeUserID, user = null) => {
    const waiting = [...games.values()]
        .filter(
            (game) =>
                game.rated &&
                game.status === "waiting" &&
                game.timeControl === timeControl &&
                String(game.player1?.id ?? "") !== String(excludeUserID ?? ""),
        )
        .sort((a, b) => (a.queuedAt ?? 0) - (b.queuedAt ?? 0))

    if (user === null) {
        return waiting[0]
    }

    const myRating = ratingForUser(user, timeControl)

    if (myRating === null) {
        return waiting[0]
    }

    const myWindow = rankedWindowFor(isProvisionalUser(user, timeControl), 0)

    return waiting.find((game) => {
        if (game.creatorRating === null || game.creatorRating === undefined) {
            return true
        }

        const waitedSeconds = (Date.now() - (game.queuedAt ?? Date.now())) / 1000
        const theirWindow = rankedWindowFor(
            game.creatorProvisional,
            waitedSeconds,
        )

        return Math.abs(myRating - game.creatorRating) <= Math.max(myWindow, theirWindow)
    })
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

export const joinGame = (gameID, user, { allowPrivate = false } = {}) => {
    const game = getGame(gameID)

    if (!game) {
        return { error: "game_not_found" }
    }

    // Tournament tables are reserved for the two paired players
    if (game.allowedIDs && !game.allowedIDs.includes(String(user?.id))) {
        return { error: "not_a_player" }
    }

    if (game.rated && user?.guest) {
        return { error: "login_required" }
    }

    if (isPlayer(game, user)) {
        return { game, rejoined: true }
    }

    // Private tables are only reachable through their code, never by the URL
    // that carries the game id.
    if (game.private && !allowPrivate) {
        return { error: "private_game" }
    }

    if (!canAccessRatingWindow(game, user)) {
        return { error: !user || user.guest ? "login_required" : "outside_rating_window" }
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

/**
 * Puts a ranked table back in the queue when the remote game could not be
 * created (for example, one of the players cannot pay the entry fee).
 */
export const revertJoin = (game, user) => {
    if (!game || game.status !== "playing") {
        return { error: "game_not_playing" }
    }

    if (!game.rated) {
        return { error: "not_revertible" }
    }

    if (!isPlayer(game, user) || game.player1?.id === user?.id) {
        return { error: "not_a_player" }
    }

    if (game.white?.id === user.id) {
        game.white = null
    }

    if (game.black?.id === user.id) {
        game.black = null
    }

    game.player2 = null
    game.status = "waiting"
    game.startedAt = null
    game.turn = "white"
    game.board = generateBoard()
    game.winner = null
    game.result = null
    game.resultReason = null
    game.lastMove = null
    game.drawOffer = null
    game.disconnected = { white: null, black: null }
    game.abandoned = null
    game.moves = []
    game.twentyMoveCounts = { white: 0, black: 0 }
    game.forca = createForcaState(game.board)
    game.positionCounts = new Map([
        [getPositionKey(game.board, "white"), 1],
    ])
    game.timeLeft = null
    game.increment = 0
    game.turnStartedAt = null
    game.firstMoveDeadline = null
    game.finishedAt = null
    game.settled = false
    game.dbGameID = null
    game.registration = null

    return { game }
}

/**
 * Private casual tables are not listed in the lobby; the opponent joins with
 * the code (or the link that contains it).
 */
export const joinGameByCode = (code, user) => {
    const normalized = String(code ?? "").trim().toUpperCase()

    if (normalized.length === 0) {
        return { error: "invalid_code" }
    }

    const game = [...games.values()].find(
        (candidate) =>
            candidate.joinCode === normalized && candidate.status === "waiting",
    )

    if (!game) {
        return { error: "code_not_found" }
    }

    return joinGame(game.id, user, { allowPrivate: true })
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
        // The first move is free: no clock is charged until the grace ends.
        const elapsed =
            game.turnStartedAt === null
                ? 0
                : (Date.now() - game.turnStartedAt) / 1000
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

    const record = {
        number: game.moves.length + 1,
        color,
        from: { ...legalMove.from },
        to: { ...legalMove.to },
        path: legalMove.path.map((square) => ({ ...square })),
        captured: legalMove.captured.map((square) => ({ ...square })),
        promoted,
    }

    game.board = nextBoard
    game.lastMove = record
    game.moves.push(record)

    game.turn = otherColor(color)
    game.turnStartedAt = game.timeLeft !== null ? Date.now() : null
    game.firstMoveDeadline = null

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

/**
 * Marks every active game the player is part of as "waiting for reconnect".
 * The grace period itself is enforced by the per-second tick, so no timers
 * leak when the process restarts.
 */
export const markUserDisconnected = (userID) => {
    const changed = []

    for (const game of games.values()) {
        if (game.status !== "playing") continue

        const color = colorOf(game, { id: String(userID) })

        if (color === null) continue

        game.disconnected[color] = Date.now()
        changed.push(game)
    }

    return changed
}

export const markUserConnected = (userID) => {
    const changed = []

    for (const game of games.values()) {
        if (game.status !== "playing") continue

        const color = colorOf(game, { id: String(userID) })

        if (color === null) continue

        let touched = false

        if (game.disconnected[color] !== null) {
            game.disconnected[color] = null
            touched = true
        }

        // A player who returns before the opponent claims can resume.
        if (game.abandoned !== null && game.abandoned.color === color) {
            game.abandoned = null
            touched = true
        }

        if (touched) {
            changed.push(game)
        }
    }

    return changed
}

/**
 * Turns expired grace periods into an "abandoned" state. The opponent decides
 * whether to claim the victory, Lichess-style, instead of the server awarding
 * it automatically.
 */
export const tickAbandonment = (graceSeconds) => {
    const changed = []
    const now = Date.now()

    for (const game of games.values()) {
        if (game.status !== "playing" || game.abandoned !== null) continue

        for (const color of ["white", "black"]) {
            const since = game.disconnected[color]

            if (since === null || since === undefined) continue

            if ((now - since) / 1000 < graceSeconds) continue

            game.abandoned = {
                color,
                at: new Date(since).toISOString(),
            }
            changed.push(game)

            break
        }
    }

    return changed
}

export const claimAbandonedGame = (game, user) => {
    if (!game || game.status !== "playing") {
        return { error: "game_not_playing" }
    }

    if (!isPlayer(game, user)) {
        return { error: "not_a_player" }
    }

    if (game.abandoned === null) {
        return { error: "no_abandonment" }
    }

    if (colorOf(game, user) === game.abandoned.color) {
        return { error: "cannot_claim_own_abandonment" }
    }

    finish(game, otherColor(game.abandoned.color), "abandonment")

    return { game, finished: true }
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
 * The first player has a free first-move window. If it expires without a
 * move, the game is aborted instead of silently starting the clock.
 */
const abortFirstMoveTimeout = (game) => {
    game.status = "aborted"
    game.winner = null
    game.result = null
    game.resultReason = "first_move_timeout"
    game.finishedAt = new Date().toISOString()
    game.turnStartedAt = null
    game.firstMoveDeadline = null
}

/**
 * Advances server-side clocks. Called once per second by the WebSocket server.
 * Returns the games whose clock timed out and the games aborted for missing
 * the first-move window so the caller can emit updates.
 */
export const tickClocks = () => {
    const finished = []
    const aborted = []
    const now = Date.now()

    for (const game of games.values()) {
        if (game.status !== "playing" || game.timeLeft === null) continue

        if (
            game.firstMoveDeadline !== null &&
            game.firstMoveDeadline !== undefined &&
            now >= game.firstMoveDeadline
        ) {
            abortFirstMoveTimeout(game)
            aborted.push(game)
            continue
        }

        if (game.turnStartedAt === null) continue

        const remaining =
            game.timeLeft[game.turn] - (now - game.turnStartedAt) / 1000

        if (remaining > 0) continue

        game.timeLeft[game.turn] = 0
        finish(game, otherColor(game.turn), "timeout")
        finished.push(game)
    }

    return { finished, aborted }
}

export const serializeGame = (game) => {
    return {
        id: game.id,
        dbGameID: game.dbGameID ?? null,
        settled: Boolean(game.settled),
        status: game.status,
        timeControl: game.timeControl,
        isPublic: game.isPublic,
        private: game.private,
        joinCode: game.joinCode,
        rated: game.rated,
        mode: game.mode,
        ratingWindow: game.ratingWindow,
        creatorRating: game.creatorRating,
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
        history: game.moves,
        lastMove: game.lastMove,
        timeLeft: game.timeLeft,
        increment: game.increment,
        turnStartedAt: game.turnStartedAt,
        firstMoveDeadline: game.firstMoveDeadline,
        drawOffer: game.drawOffer,
        disconnected: game.disconnected,
        abandoned: game.abandoned,
        createdAt: game.createdAt,
        startedAt: game.startedAt,
        finishedAt: game.finishedAt,
        serverTime: Date.now(),
    }
}

export const serializeLobbyGame = (game) => {
    return {
        id: game.id,
        status: game.status,
        timeControl: game.timeControl,
        isPublic: game.isPublic,
        private: game.private,
        rated: game.rated,
        mode: game.mode,
        ratingWindow: game.ratingWindow,
        creatorRating: game.creatorRating,
        creatorProvisional: game.creatorProvisional,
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

export const serializeLobby = (user = null) => {
    return [...games.values()]
        .filter(
            (game) =>
                game.isPublic &&
                game.status !== "finished" &&
                game.status !== "aborted",
        )
        .filter((game) => canAccessRatingWindow(game, user))
        .map(serializeLobbyGame)
        .sort((a, b) => b.id - a.id)
}

export const removeGame = (gameID) => {
    games.delete(Number(gameID))
}

export const colorOfUser = colorOf
