import test from "node:test"
import assert from "node:assert/strict"

import {
    claimAbandonedGame,
    createGame,
    joinGame,
    markUserConnected,
    markUserDisconnected,
    tickAbandonment,
} from "../state/game.js"

const player = (id, name) => ({ id: String(id), name, guest: false })

const playingGame = () => {
    const host = player(800, "Host")
    const guest = player(801, "Guest")
    const game = createGame({
        user: host,
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
    })

    joinGame(game.id, guest)

    return { game, host, guest }
}

test("a disconnect starts a grace period instead of finishing the game", () => {
    const { game } = playingGame()

    const changed = markUserDisconnected("801")

    assert.equal(changed.length, 1)
    assert.ok(game.disconnected.black)
    assert.equal(game.status, "playing")
    assert.equal(tickAbandonment(60).length, 0)
})

test("an expired grace period marks the game as abandoned", () => {
    const { game } = playingGame()

    markUserDisconnected("801")
    game.disconnected.black = Date.now() - 61_000

    const changed = tickAbandonment(60)

    assert.equal(changed.length, 1)
    assert.equal(game.abandoned.color, "black")
    assert.equal(game.status, "playing")
})

test("the opponent can claim the victory after an abandonment", () => {
    const { game, host } = playingGame()

    markUserDisconnected("801")
    game.disconnected.black = Date.now() - 61_000
    tickAbandonment(60)

    const result = claimAbandonedGame(game, host)

    assert.equal(result.finished, true)
    assert.equal(game.status, "finished")
    assert.equal(game.result, "white")
    assert.equal(game.resultReason, "abandonment")
})

test("only the opponent can claim, and reconnecting inside the window cancels it", () => {
    const { game, guest } = playingGame()

    markUserDisconnected("801")
    game.disconnected.black = Date.now() - 61_000
    tickAbandonment(60)

    assert.equal(claimAbandonedGame(game, guest).error, "cannot_claim_own_abandonment")

    markUserConnected("801")

    assert.equal(game.abandoned, null)
    assert.equal(game.disconnected.black, null)
    assert.equal(claimAbandonedGame(game, guest).error, "no_abandonment")
})
