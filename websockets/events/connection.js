export const handleConnectionEvents = (io, socket) => {
    /**
     * Intermediate submission requirement R2.
     * Echo the received payload back to the sender.
     */
    socket.on("echo", (message) => {
        console.log(`[Echo] ${socket.id}: ${message}`)
        socket.emit("echo", message)
    })

    socket.on("disconnect", (reason) => {
        console.log(`[Connection] Socket ${socket.id} disconnected: ${reason}`)
    })
}
