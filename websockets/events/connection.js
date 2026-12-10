import {
    addUser,
    getUserCount,
    getUserSocketCount,
    removeUser,
} from "../state/connection.js"
import {
    markUserConnected,
    markUserDisconnected,
    removeWaitingRankedGamesFor,
    serializeGame,
} from "../state/game.js"
import { resolveSocketIdentity } from "../auth.js"

const room = (gameID) => `game-${gameID}`

const emitPresence = (io, games) => {
    for (const game of games) {
        io.to(room(game.id)).emit("game-change", serializeGame(game))
    }
}

export const handleConnectionEvents = (io, socket) => {
    /**
     * Echo the received payload back to the sender.
     */
    socket.on("echo", (message) => {
        console.log(`[Echo] ${socket.id}: ${message}`)
        socket.emit("echo", message)
    })

    socket.on("join", (payload = {}) => {
        // Registered players are identified by the verified handshake token.
        // The payload is only a display-name hint for guests.
        const user = resolveSocketIdentity(socket, payload)
        const added = addUser(socket, user)

        if (added === null) {
            socket.emit("game-error", {
                code: "not_authenticated",
                message: "É preciso uma identidade para entrar no lobby.",
            })

            return
        }

        console.log(`[Connection] ${added.name} joined the server`)
        console.log(`[Connection] ${getUserCount()} users online`)

        // The player may have reconnected inside the grace window: clear the
        // abandonment flags before the opponent can claim.
        emitPresence(io, markUserConnected(added.id))
    })

    socket.on("leave", () => {
        const user = removeUser(socket.id)

        if (user) {
            console.log(`[Connection] ${user.name} left the server`)
        }

        console.log(`[Connection] ${getUserCount()} users online`)
    })

    socket.on("disconnect", (reason) => {
        const user = removeUser(socket.id)

        console.log(`[Connection] Socket ${socket.id} disconnected: ${reason}`)

        if (user) {
            // Another tab may still be open: only the last socket disconnecting
            // starts the abandon timer.
            if (getUserSocketCount(user.id) === 0) {
                removeWaitingRankedGamesFor(user.id)
                emitPresence(io, markUserDisconnected(user.id))
                console.log(`[Connection] ${user.name} is offline`)
            }
        }

        console.log(`[Connection] ${getUserCount()} users online`)
    })
}
