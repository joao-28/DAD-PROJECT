import test, { afterEach } from 'node:test'
import assert from 'node:assert/strict'

import { config } from '../config.js'
import { persistFinishedGame } from '../services/persistence.js'

const originalFetch = globalThis.fetch
const originalApiUrl = config.apiUrl
const originalToken = config.internalToken

afterEach(() => {
    globalThis.fetch = originalFetch
    config.apiUrl = originalApiUrl
    config.internalToken = originalToken
})

test('a 409 on finish reconciles the remote aborted game and stops retrying', async () => {
    config.apiUrl = 'http://api.test/api'
    config.internalToken = 'secret-token'

    const requests = []

    globalThis.fetch = async (url) => {
        requests.push(String(url))

        if (String(url).endsWith('/internal/games/55/finish')) {
            return new Response(
                JSON.stringify({ message: 'This game was aborted.' }),
                { status: 409 },
            )
        }

        if (String(url).endsWith('/internal/games/55')) {
            return new Response(
                JSON.stringify({
                    data: {
                        id: 55,
                        status: 'aborted',
                        result: null,
                        result_reason: 'tournament_cancelled',
                        finished_at: '2026-12-19T20:00:00+00:00',
                        white_player: { id: 1 },
                        black_player: { id: 2 },
                    },
                }),
            )
        }

        throw new Error(`Unexpected request: ${url}`)
    }

    const game = {
        id: 10,
        dbGameID: 55,
        status: 'finished',
        result: 'white',
        resultReason: 'capture_all',
        startedAt: '2026-12-19T19:50:00+00:00',
        finishedAt: '2026-12-19T20:00:00+00:00',
        moves: [],
        white: { id: '1' },
        black: { id: '2' },
    }

    const persisted = await persistFinishedGame(game)

    assert.equal(persisted, true)
    assert.equal(game.settled, true)
    assert.equal(game.status, 'aborted')
    assert.equal(game.result, null)
    assert.equal(game.resultReason, 'tournament_cancelled')
    assert.equal(game.finishedAt, '2026-12-19T20:00:00+00:00')
    assert.equal(game.winner, null)
    assert.equal(game.persistenceAttempts, 0)
    assert.equal(game.persistenceError, null)
    assert.equal(
        requests.filter((url) => url.endsWith('/finish')).length,
        1,
    )
})
