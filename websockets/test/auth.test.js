import test, { afterEach } from 'node:test'
import assert from 'node:assert/strict'
import { authenticateIdentity } from '../services/auth.js'
import { config } from '../config.js'

const originalFetch = globalThis.fetch
const originalApiUrl = config.apiUrl

afterEach(() => {
  globalThis.fetch = originalFetch
  config.apiUrl = originalApiUrl
})

test('a registered identity comes from the API, not the client payload', async () => {
  config.apiUrl = 'http://api.test/api'
  globalThis.fetch = async (url, options) => {
    assert.equal(url, 'http://api.test/api/users/me')
    assert.equal(options.headers.Authorization, 'Bearer valid-test-token')
    return new Response(JSON.stringify({ data: { id: 7, name: 'Test User' } }))
  }

  const result = await authenticateIdentity({ token: 'valid-test-token', id: 99, name: 'Forged' })

  assert.deepEqual(result.identity, { id: '7', name: 'Test User', guest: false })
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
