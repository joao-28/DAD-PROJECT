export const config = {
    port: Number(process.env.PORT) || 3000,
    corsOrigin: process.env.CORS_ORIGIN || "*",
    path: process.env.SOCKET_PATH || "/socket.io",
    apiUrl: process.env.API_URL || "",
    internalToken: process.env.INTERNAL_API_TOKEN || "",
}
