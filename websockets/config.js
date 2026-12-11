import { existsSync } from "node:fs"
import { dirname, join } from "node:path"
import { fileURLToPath } from "node:url"

const envPath = join(dirname(fileURLToPath(import.meta.url)), ".env")

// Load `.env` no matter how the server is started (`node index.js`,
// `npm run dev`, Docker). Real environment variables always win, so the
// deployments keep injecting their own values.
if (!process.env.API_URL && existsSync(envPath)) {
    try {
        process.loadEnvFile(envPath)
    } catch (error) {
        console.warn(`[Config] Não foi possível ler o .env: ${error.message}`)
    }
}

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

if (!config.apiUrl) {
    console.warn(
        "[Config] API_URL em falta: a autenticação do socket vai falhar. " +
            "Cria websockets/.env a partir de .env.example.",
    )
}
