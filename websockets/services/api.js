import { config } from "../config.js"

export class RemoteGameError extends Error {
    constructor(code, message, status = null) {
        super(message)
        this.name = "RemoteGameError"
        this.code = code
        this.status = status
    }
}

const parseErrorBody = (body) => {
    if (!body) {
        return null
    }

    try {
        return JSON.parse(body)
    } catch {
        return null
    }
}

const classifyRemoteGameError = (error) => {
    const payload = parseErrorBody(error.body)
    const errors = payload?.errors ?? {}
    const message = String(payload?.message ?? error.message ?? "")

    if (
        error.status === 422 &&
        (Object.hasOwn(errors, "balance") ||
            /balance|saldo/i.test(message))
    ) {
        return new RemoteGameError(
            "insufficient_funds",
            "Saldo insuficiente para pagar a taxa de entrada ranked.",
            error.status,
        )
    }

    return new RemoteGameError(
        "registration_failed",
        "Não foi possível registar a partida ranked.",
        error.status ?? null,
    )
}

const request = async (path, options = {}) => {
    if (!config.apiUrl || !config.internalToken) {
        return null
    }

    const response = await fetch(`${config.apiUrl}${path}`, {
        ...options,
        signal: AbortSignal.timeout(5000),
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Internal-Token": config.internalToken,
            ...(options.headers || {}),
        },
    })

    if (!response.ok) {
        const body = await response.text().catch(() => "")
        const error = new Error(
            `[API] ${response.status} ${response.statusText} ${body}`.trim(),
        )
        error.status = response.status
        error.body = body
        throw error
    }

    return response.json().catch(() => null)
}

/**
 * Registers a game in Laravel so the result can be persisted and the players
 * can find it in their match history. Ranked games are created with
 * is_rated=true, which is what makes the settlement service update Elo and
 * charge the entry fee. Guests have no user row, and local runs without an API
 * configured skip the call so in-memory games keep working.
 */
export const createRemoteGame = async ({
    whitePlayerID,
    blackPlayerID,
    timeControl,
    isRated = false,
}) => {
    if (!isRegisteredID(whitePlayerID) || !isRegisteredID(blackPlayerID)) {
        return null
    }

    try {
        const payload = await request("/internal/games", {
            method: "POST",
            body: JSON.stringify({
                white_player_id: Number(whitePlayerID),
                black_player_id: Number(blackPlayerID),
                time_control: timeControl,
                is_rated: Boolean(isRated),
            }),
        })

        return payload?.data?.id ?? null
    } catch (error) {
        console.error(error.message)
        throw classifyRemoteGameError(error)
    }
}

export const finishRemoteGame = async ({
    gameID,
    result,
    reason,
    startedAt,
}) => {
    if (gameID === null || gameID === undefined) {
        return
    }

    try {
        await request(`/internal/games/${gameID}/finish`, {
            method: "POST",
            body: JSON.stringify({
                result,
                reason: reason || null,
                started_at: startedAt || null,
            }),
        })
    } catch (error) {
        console.error(error.message)
    }
}

/**
 * Stores a move in Laravel so the match can be replayed from the database.
 * The Node engine is authoritative; Laravel only persists the sequence.
 */
export const appendRemoteMove = async ({
    gameID,
    playerID,
    number,
    path,
    captured,
    promoted = false,
}) => {
    if (gameID === null || gameID === undefined || !isRegisteredID(playerID)) {
        return
    }

    if (!Array.isArray(path) || path.length < 2) {
        return
    }

    try {
        await request(`/internal/games/${gameID}/moves`, {
            method: "POST",
            body: JSON.stringify({
                player_id: Number(playerID),
                number,
                from: squareName(path[0]),
                to: squareName(path.at(-1)),
                path,
                captured: Array.isArray(captured) ? captured : [],
                is_promotion: Boolean(promoted),
            }),
        })
    } catch (error) {
        console.error(error.message)
    }
}

const squareName = ({ row, col }) => {
    return `${String.fromCharCode(97 + col)}${8 - row}`
}

const isRegisteredID = (value) => {
    return /^\d+$/.test(String(value ?? ""))
}

export const getRemoteGame = async (gameID) => {
    try {
        const payload = await request(`/internal/games/${gameID}`)

        return payload?.data ?? null
    } catch (error) {
        console.error(error.message)
        return null
    }
}
