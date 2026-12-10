import { addUser, getUserCount, removeUser } from "../state/connection.js"
import { removeWaitingRankedGamesFor } from "../state/game.js"
import { resolveSocketIdentity } from "../auth.js"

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
            removeWaitingRankedGamesFor(user.id)
            console.log(`[Connection] ${user.name} is offline`)
        }

        console.log(`[Connection] ${getUserCount()} users online`)
    })
}
