import { createServer } from "node:http"
import { Server } from "socket.io"

import { config } from "./config.js"
import { socketAuth } from "./auth.js"
import { handleConnectionEvents } from "./events/connection.js"
import { handleClockTick, handleGameEvents } from "./events/game.js"

export const server = {
    http: null,
    io: null,
    clock: null,
}

const handleHttpRequest = (request, response) => {
    if (request.url === "/health") {
        response.writeHead(200, { "Content-Type": "text/plain" })
        response.end("ok")
        return
    }

    response.writeHead(404, { "Content-Type": "text/plain" })
    response.end("not found")
}

export const serverStart = (port = config.port) => {
    server.http = createServer(handleHttpRequest)

    const allowedOrigins = config.corsOrigin
        .split(",")
        .map((origin) => origin.trim())
        .filter(Boolean)

    server.io = new Server(server.http, {
        path: config.path,
        cors: {
            // No list means the socket is only reachable from the same origin.
            origin: allowedOrigins.length > 0 ? allowedOrigins : false,
        },
    })

    server.io.use(socketAuth)

    server.io.on("connection", (socket) => {
        console.log(`[Connection] New socket ${socket.id}`)
        handleConnectionEvents(server.io, socket)
        handleGameEvents(server.io, socket)
    })

    server.clock = setInterval(() => handleClockTick(server.io), 1000)

    server.http.listen(port, () => {
        console.log(`[Server] HTTP and Socket.IO listening on port ${port}`)
    })

    return server
}
