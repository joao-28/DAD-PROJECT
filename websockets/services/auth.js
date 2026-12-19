import { randomBytes, randomUUID } from 'node:crypto'
import { config } from '../config.js'

const guestSessions = new Map()
const guestLifetime = 12 * 60 * 60 * 1000
let nextCleanup = 0

const authError = (code, message) => Object.assign(new Error(message), { code })

const RATING_FORMATS = ['blitz', 'rapid', 'classical']

const toFiniteNumber = (value) => {
  if (value === null || value === undefined || value === '') {
    return null
  }

  const number = Number(value)

  return Number.isFinite(number) ? number : null
}

/**
 * Keeps only the rating fields the WebSocket server trusts when comparing
 * rating windows. A missing or malformed entry stays null instead of turning
 * into rating 0.
 */
export const normalizeRatings = (ratings) => {
  if (!ratings || typeof ratings !== 'object' || Array.isArray(ratings)) {
    return null
  }

  return Object.fromEntries(
    RATING_FORMATS.map((format) => {
      const entry = ratings[format]

      if (!entry || typeof entry !== 'object' || Array.isArray(entry)) {
        return [
          format,
          { rating: null, rating_deviation: null, is_provisional: false },
        ]
      }

      return [
        format,
        {
          rating: toFiniteNumber(entry.rating),
          rating_deviation: toFiniteNumber(entry.rating_deviation),
          is_provisional: Boolean(entry.is_provisional),
        },
      ]
    }),
  )
}

const registeredIdentity = async (token) => {
  if (!config.apiUrl) {
    throw authError('authentication_unavailable', 'O servidor de jogo não tem API_URL configurado.')
  }

  let response
  let payload

  try {
    response = await fetch(`${config.apiUrl.replace(/\/+$/, '')}/users/me`, {
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
      },
      signal: AbortSignal.timeout(5000),
    })

    if (response.status === 401 || response.status === 403) {
      throw authError('invalid_token', 'A sessão não é válida. Volta a iniciar sessão.')
    }

    if (!response.ok) {
      throw authError('authentication_unavailable', 'Não foi possível validar a sessão na API.')
    }

    payload = await response.json()
  } catch (error) {
    if (error.code === 'invalid_token' || error.code === 'authentication_unavailable') {
      throw error
    }

    throw authError('authentication_unavailable', 'Não foi possível contactar a API para validar a sessão.')
  }

  const user = payload?.data ?? payload

  if (!user || !/^\d+$/.test(String(user.id ?? '')) || Number(user.id) <= 0) {
    throw authError('authentication_unavailable', 'A API devolveu uma identidade inválida.')
  }

  return {
    id: String(user.id),
    name: String(user.name || 'Utilizador'),
    guest: false,
    photo_url: typeof user.photo_url === 'string' && user.photo_url ? user.photo_url : null,
    ratings: normalizeRatings(user.ratings),
  }
}

const guestIdentity = (guestToken) => {
  const now = Date.now()

  if (now >= nextCleanup) {
    for (const [key, session] of guestSessions) {
      if (session.expiresAt <= now) guestSessions.delete(key)
    }

    nextCleanup = now + 60_000
  }

  const existing = typeof guestToken === 'string'
    ? guestSessions.get(guestToken)
    : undefined

  if (existing && existing.expiresAt > now) {
    existing.expiresAt = now + guestLifetime
    return { identity: { ...existing.identity }, guestToken }
  }

  const identity = {
    id: `guest-${randomUUID()}`,
    name: `Convidado-${randomBytes(2).toString('hex').toUpperCase()}`,
    guest: true,
    photo_url: null,
  }
  const nextToken = randomBytes(32).toString('hex')

  guestSessions.set(nextToken, { identity, expiresAt: now + guestLifetime })

  return { identity: { ...identity }, guestToken: nextToken }
}

export const authenticateIdentity = async (payload) => {
  if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
    throw authError('invalid_payload', 'Pedido de identificação inválido.')
  }

  const token = payload.token

  if (token !== undefined && token !== null && token !== '') {
    if (typeof token !== 'string' || token.length > 2048 || /[\r\n]/.test(token)) {
      throw authError('invalid_token', 'Token de sessão inválido.')
    }

    return { identity: await registeredIdentity(token), guestToken: null }
  }

  return guestIdentity(payload.guestToken)
}
