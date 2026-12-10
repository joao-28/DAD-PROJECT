import { config } from "../config.js"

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
        throw new Error(`[API] ${response.status} ${response.statusText} ${body}`.trim())
    }

    return response.json().catch(() => null)
}

/**
 * Registers a game in Laravel so the result can be persisted and the players
 * can find it in their match history. Ranked games are created with
 * is_rated=true, which is what makes the settlement service update Elo.
 * Guests have no user row, so the call is skipped for them.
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
        return null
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

const isRegisteredID = (value) => {
    return /^\d+$/.test(String(value ?? ""))
}
