import { config } from "./config.js"
import { normalizeRatings } from "./services/auth.js"

/**
 * Verifies a Sanctum token against the Laravel API and returns the public
 * identity the rest of the WebSocket server is allowed to trust.
 */
export const resolveUserFromToken = async (token) => {
    if (!token || !config.apiUrl) {
        return null
    }

    try {
        const response = await fetch(`${config.apiUrl}/users/me`, {
            headers: {
                Accept: "application/json",
                Authorization: `Bearer ${token}`,
            },
            signal: AbortSignal.timeout(5000),
        })

        if (!response.ok) {
            return null
        }

        const body = await response.json()
        const user = body?.data ?? body

        if (!user?.id) {
            return null
        }

        return {
            id: String(user.id),
            name: String(user.name || "Jogador"),
            guest: false,
            photo_url: typeof user.photo_url === "string" && user.photo_url ? user.photo_url : null,
            ratings: normalizeRatings(user.ratings),
        }
    } catch {
        return null
    }
}

/**
 * Socket.IO handshake middleware. A connection with a valid token is bound to
 * the verified user; a connection without one is a guest and must never be
 * able to claim a registered identity through `join`.
 */
export const createSocketAuth = ({ verifyToken = resolveUserFromToken } = {}) => {
    return async (socket, next) => {
        const token = socket.handshake?.auth?.token

        if (!token) {
            socket.data.user = null

            return next()
        }

        const user = await verifyToken(token)

        if (user === null) {
            return next(new Error("unauthorized"))
        }

        socket.data.user = user

        return next()
    }
}

export const socketAuth = createSocketAuth()

/**
 * The identity the lobby stores for a socket. A verified handshake always
 * wins over anything the client sends; only guests get a server-generated id.
 */
export const resolveSocketIdentity = (socket, payload = {}) => {
    if (socket.data?.user) {
        return socket.data.user
    }

    const requested =
        typeof payload?.name === "string" ? payload.name.trim().slice(0, 24) : ""

    return {
        id: `guest-${socket.id}`,
        name: requested || `Convidado-${socket.id.slice(0, 4).toUpperCase()}`,
        guest: true,
        photo_url: null,
    }
}
