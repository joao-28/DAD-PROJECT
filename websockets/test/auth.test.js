import test, { afterEach } from 'node:test'
import assert from 'node:assert/strict'

import { createSocketAuth, resolveSocketIdentity } from '../auth.js'
import { authenticateIdentity } from '../services/auth.js'
import { config } from '../config.js'

const makeSocket = (auth) => ({
    handshake: { auth },
    data: {},
})

const runMiddleware = (middleware, socket) => {
    return new Promise((resolve) => {
        middleware(socket, (error) => resolve(error ?? null))
    })
}

const originalFetch = globalThis.fetch
const originalApiUrl = config.apiUrl

afterEach(() => {
  globalThis.fetch = originalFetch
  config.apiUrl = originalApiUrl
})

test("a valid token binds the socket to the verified user", async () => {
    const middleware = createSocketAuth({
        verifyToken: async () => ({ id: "7", name: "Ana", guest: false }),
    })
    const socket = makeSocket({ token: "valid-token" })

    const error = await runMiddleware(middleware, socket)

    assert.equal(error, null)
    assert.deepEqual(socket.data.user, { id: "7", name: "Ana", guest: false })
})

test("an invalid token rejects the connection", async () => {
    const middleware = createSocketAuth({
        verifyToken: async () => null,
    })
    const socket = makeSocket({ token: "invalid-token" })

    const error = await runMiddleware(middleware, socket)

    assert.ok(error instanceof Error)
    assert.equal(error.message, "unauthorized")
    assert.equal(socket.data.user, undefined)
})

test("a connection without a token stays a guest", async () => {
    const middleware = createSocketAuth({
        verifyToken: async () => {
            throw new Error("the verifier must not run for guests")
        },
    })
    const socket = makeSocket({})

    const error = await runMiddleware(middleware, socket)

    assert.equal(error, null)
    assert.equal(socket.data.user, null)
})

test("a verified user cannot be impersonated through join", () => {
    const socket = {
        id: "abc123",
        data: { user: { id: "7", name: "Ana", guest: false } },
    }

    const identity = resolveSocketIdentity(socket, {
        id: "999",
        name: "Mallory",
        guest: false,
    })

    assert.deepEqual(identity, { id: "7", name: "Ana", guest: false })
})

test("guests get a server-generated id and keep only the display name", () => {
    const socket = { id: "xyz789", data: { user: null } }

    const identity = resolveSocketIdentity(socket, {
        id: "999",
        name: "  Rui  ",
        guest: false,
    })

    assert.deepEqual(identity, {
        id: "guest-xyz789",
        name: "Rui",
        guest: true,
        photo_url: null,
    })
})

test('a registered identity comes from the API, not the client payload', async () => {
  config.apiUrl = 'http://api.test/api'
  globalThis.fetch = async (url, options) => {
    assert.equal(url, 'http://api.test/api/users/me')
    assert.equal(options.headers.Authorization, 'Bearer valid-test-token')
    return new Response(
      JSON.stringify({
        data: {
          id: 7,
          name: 'Test User',
          photo_url: 'https://cdn.test/ana.png',
          ratings: {
            blitz: { rating: 1540, rating_deviation: 90, is_provisional: false },
            rapid: { rating: null, rating_deviation: null, is_provisional: false },
            classical: { rating: 'not-a-number', rating_deviation: 120, is_provisional: true },
          },
        },
      }),
    )
  }

  const result = await authenticateIdentity({ token: 'valid-test-token', id: 99, name: 'Forged' })

  assert.deepEqual(result.identity, {
    id: '7',
    name: 'Test User',
    guest: false,
    photo_url: 'https://cdn.test/ana.png',
    ratings: {
      blitz: { rating: 1540, rating_deviation: 90, is_provisional: false },
      rapid: { rating: null, rating_deviation: null, is_provisional: false },
      classical: { rating: null, rating_deviation: 120, is_provisional: true },
    },
  })
  assert.equal(result.guestToken, null)
})

test('a claimed ID without a token becomes a new guest identity', async () => {
  const result = await authenticateIdentity({ id: 7, name: 'Forged', guest: false })

  assert.equal(result.identity.guest, true)
  assert.notEqual(result.identity.id, '7')
  assert.match(result.guestToken, /^[a-f0-9]{64}$/)
})

test('the private guest credential restores the same identity', async () => {
  const first = await authenticateIdentity({})
  const restored = await authenticateIdentity({ guestToken: first.guestToken })

  assert.deepEqual(restored.identity, first.identity)
})

test('a guest ID alone cannot restore another guest session', async () => {
  const first = await authenticateIdentity({})
  const forged = await authenticateIdentity({ id: first.identity.id })

  assert.notEqual(forged.identity.id, first.identity.id)
})

test('invalid registered tokens are rejected', async () => {
  config.apiUrl = 'http://api.test/api'
  globalThis.fetch = async () => new Response('{}', { status: 401 })

  await assert.rejects(authenticateIdentity({ token: 'invalid-test-token' }), { code: 'invalid_token' })
})

test('an unavailable API rejects account identification', async () => {
  config.apiUrl = 'http://api.test/api'
  globalThis.fetch = async () => { throw new Error('network unavailable') }

  await assert.rejects(authenticateIdentity({ token: 'test-token' }), { code: 'authentication_unavailable' })
})
