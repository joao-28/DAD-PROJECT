import { addUser, getUserCount, removeUser } from "../state/connection.js"
import { removeWaitingRankedGamesFor } from "../state/game.js"

export const handleConnectionEvents = (io, socket) => {
    /**
     * Intermediate submission requirement R2.
     * Echo the received payload back to the sender.
     */
    socket.on("echo", (message) => {
        console.log(`[Echo] ${socket.id}: ${message}`)
        socket.emit("echo", message)
    })

    socket.on("join", (user) => {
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
