import { config } from '../config.js'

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
        throw new Error('API_URL or INTERNAL_API_TOKEN is not configured.')
    }

    const response = await fetch(
        `${config.apiUrl.replace(/\/+$/, '')}${path}`,
        {
            ...options,
            signal: AbortSignal.timeout(5000),
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Internal-Token': config.internalToken,
                ...(options.headers || {}),
            },
        },
    )

    if (!response.ok) {
        const body = await response.text().catch(() => '')
        const error = new Error(
            `[API] ${response.status} ${response.statusText} ${body}`.trim(),
        )
        error.status = response.status
        error.body = body
        throw error
    }

    return response.json()
}

export const isRegisteredID = (value) =>
    /^[1-9]\d*$/.test(String(value ?? ''))

export const createRemoteGame = async ({
    whitePlayerID,
    blackPlayerID,
    timeControl,
    isPublic = true,
    externalID,
    isRated = false,
}) => {
    if (
        !isRegisteredID(whitePlayerID) ||
        !isRegisteredID(blackPlayerID)
    ) {
        return null
    }

    try {
        const payload = await request('/internal/games', {
            method: 'POST',
            body: JSON.stringify({
                external_id: externalID,
                white_player_id: Number(whitePlayerID),
                black_player_id: Number(blackPlayerID),
                time_control: timeControl,
                is_rated: Boolean(isRated),
                is_public: isPublic,
            }),
        })

        const id = payload?.data?.id

        if (!isRegisteredID(id)) {
            throw new Error('The API returned an invalid game ID.')
        }

        return Number(id)
    } catch (error) {
        console.error(error.message)

        if (isRated) {
            throw classifyRemoteGameError(error)
        }

        throw error
    }
}

export const abortRemoteGame = async ({
    gameID,
    reason,
    finishedAt,
}) => {
    if (!isRegisteredID(gameID)) {
        throw new Error('The database game ID is missing.')
    }

    return request(`/internal/games/${gameID}/abort`, {
        method: 'POST',
        body: JSON.stringify({
            reason: reason || null,
            finished_at: finishedAt || null,
        }),
    })
}

export const finishRemoteGame = async ({
    gameID,
    result,
    reason,
    startedAt,
    finishedAt,
    moves,
}) => {
    if (!isRegisteredID(gameID)) {
        throw new Error('The database game ID is missing.')
    }

    if (!Array.isArray(moves)) {
        throw new Error('The complete move history is missing.')
    }

    return request(`/internal/games/${gameID}/finish`, {
        method: 'POST',
        body: JSON.stringify({
            result,
            reason: reason || null,
            started_at: startedAt || null,
            finished_at: finishedAt || null,
            moves,
        }),
    })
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



export const getRemoteGame = async (gameID) => {
    try {
        const payload = await request(`/internal/games/${gameID}`)

        return payload?.data ?? null
    } catch (error) {
        console.error(error.message)
        return null
    }
}
