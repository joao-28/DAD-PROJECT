import { config } from '../config.js'

const request = async (path, body) => {
    if (!config.apiUrl || !config.internalToken) {
        throw new Error('API_URL or INTERNAL_API_TOKEN is not configured.')
    }

    const response = await fetch(
        `${config.apiUrl.replace(/\/+$/, '')}${path}`,
        {
            method: 'POST',
            signal: AbortSignal.timeout(5000),
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Internal-Token': config.internalToken,
            },
            body: JSON.stringify(body),
        },
    )

    if (!response.ok) {
        throw new Error(
            `The API rejected ${path}: HTTP ${response.status}.`,
        )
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
}) => {
    if (
        !isRegisteredID(whitePlayerID) ||
        !isRegisteredID(blackPlayerID)
    ) {
        return null
    }

    const payload = await request('/internal/games', {
        external_id: externalID,
        white_player_id: Number(whitePlayerID),
        black_player_id: Number(blackPlayerID),
        time_control: timeControl,
        is_public: isPublic,
    })

    const id = payload?.data?.id

    if (!isRegisteredID(id)) {
        throw new Error('The API returned an invalid game ID.')
    }

    return Number(id)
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
        result,
        reason: reason || null,
        started_at: startedAt || null,
        finished_at: finishedAt || null,
        moves,
    })
}