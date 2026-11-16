export const config = {
    port: Number(process.env.PORT) || 3000,
    corsOrigin: process.env.CORS_ORIGIN || "*",
    path: process.env.SOCKET_PATH || "/socket.io",
}
