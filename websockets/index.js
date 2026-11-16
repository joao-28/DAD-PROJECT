import { serverStart } from "./server.js"
import { config } from "./config.js"

serverStart(config.port)

console.log(`[Server] Socket.IO server running on port ${config.port}`)
console.log("[Server] Waiting for connections...")
