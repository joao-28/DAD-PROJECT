export const config = {
    port: Number(process.env.PORT) || 3000,
    // Comma separated list. Empty means same-origin only (no CORS headers).
    corsOrigin: process.env.CORS_ORIGIN || "",
    path: process.env.SOCKET_PATH || "/socket.io",
    apiUrl: process.env.API_URL || "",
    internalToken: process.env.INTERNAL_API_TOKEN || "",
    // Seconds a player has to reconnect before the opponent may claim victory.
    abandonGraceSeconds: Number(process.env.ABANDON_GRACE_SECONDS) || 60,
}
