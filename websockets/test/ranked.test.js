import test from "node:test"
import assert from "node:assert/strict"

import {
    createGame,
    findWaitingRankedGame,
    isRankedTimeControl,
    joinGame,
    joinGameByCode,
    makeMove,
    rankedWindowFor,
    removeWaitingRankedGamesFor,
    serializeGame,
    serializeLobby,
    tickClocks,
} from "../state/game.js"
import { getLegalMoves } from "../game/engine.js"

const player = (id, name) => ({ id: String(id), name, guest: false })

const ratedPlayer = (id, name, format, rating, provisional = false) => ({
    ...player(id, name),
    ratings: {
        [format]: { rating, is_provisional: provisional },
    },
})

test("a ranked game is serialized with the rated flag and ranked mode", () => {
    const game = createGame({
        user: player(1, "Ana"),
        timeControl: "blitz",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    const state = serializeGame(game)

    assert.equal(state.rated, true)
    assert.equal(state.mode, "ranked")
    assert.equal(state.timeControl, "blitz")
})

test("the ranked queue pairs a second player into the waiting table", () => {
    const waiting = createGame({
        user: player(1, "Ana"),
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "random",
        rated: true,
    })

    const found = findWaitingRankedGame("rapid", 2)

    assert.equal(found.id, waiting.id)

    const result = joinGame(found.id, player(2, "Rui"))

    assert.equal(result.joined, true)
    assert.equal(result.game.status, "playing")
    assert.equal(result.game.rated, true)
})

test("the clock is frozen until the first move is played", () => {
    const host = ratedPlayer(910, "Host", "blitz", 1200)
    const guest = ratedPlayer(911, "Guest", "blitz", 1200)
    const game = createGame({
        user: host,
        timeControl: "blitz",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    joinGame(game.id, guest)

    assert.equal(game.status, "playing")
    assert.equal(game.timeLeft.white, 300)
    assert.equal(game.turnStartedAt, null)
    assert.ok(game.firstMoveDeadline > Date.now())

    const move = getLegalMoves(game.board, "white")[0]
    const result = makeMove(game, host, move.path)

    assert.equal(result.error, undefined)
    assert.equal(game.turnStartedAt !== null, true)
    assert.equal(game.firstMoveDeadline, null)
    assert.equal(game.timeLeft.white, 300)
})

test("an unused first-move window starts the clock at the deadline", () => {
    const host = ratedPlayer(920, "Host", "rapid", 1200)
    const guest = ratedPlayer(921, "Guest", "rapid", 1200)
    const game = createGame({
        user: host,
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    joinGame(game.id, guest)

    const deadline = Date.now() - 1
    game.firstMoveDeadline = deadline

    const { started } = tickClocks()

    assert.equal(started.includes(game), true)
    assert.equal(game.firstMoveDeadline, null)
    assert.equal(game.turnStartedAt, deadline)
})

test("a waiting ranked table is not matched with its own creator", () => {
    const waiting = createGame({
        user: player(9, "Solo"),
        timeControl: "classical",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    assert.equal(findWaitingRankedGame("classical", 9), undefined)
    assert.equal(findWaitingRankedGame("classical", 10).id, waiting.id)
})

test("guests cannot join a ranked game", () => {
    const waiting = createGame({
        user: player(1, "Ana"),
        timeControl: "blitz",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    const result = joinGame(waiting.id, {
        id: "guest-abcd",
        name: "Convidado-ABCD",
        guest: true,
    })

    assert.equal(result.error, "login_required")
})

test("ranked time controls exclude untimed games", () => {
    assert.equal(isRankedTimeControl("blitz"), true)
    assert.equal(isRankedTimeControl("rapid"), true)
    assert.equal(isRankedTimeControl("classical"), true)
    assert.equal(isRankedTimeControl("none"), false)
})

test("leaving the queue removes the player's waiting ranked table", () => {
    createGame({
        user: player(77, "Queue"),
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    assert.equal(removeWaitingRankedGamesFor(77), true)
    assert.equal(findWaitingRankedGame("rapid", 78), undefined)
})

test("the ranked window widens over time and starts wider for provisional players", () => {
    assert.equal(rankedWindowFor(false, 0), 100)
    assert.equal(rankedWindowFor(false, 9), 100)
    assert.equal(rankedWindowFor(false, 10), 150)
    assert.equal(rankedWindowFor(false, 25), 200)
    assert.equal(rankedWindowFor(true, 0), 200)
    assert.equal(rankedWindowFor(false, 10_000), 800)
})

test("ranked matchmaking respects the dynamic rating window", () => {
    const waiting = createGame({
        user: ratedPlayer(500, "Ana", "rapid", 1000),
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
        rated: true,
    })

    const near = ratedPlayer(501, "Rui", "rapid", 1050)

    assert.equal(findWaitingRankedGame("rapid", 501, near).id, waiting.id)

    const far = ratedPlayer(502, "Zé", "rapid", 1600)

    assert.equal(findWaitingRankedGame("rapid", 502, far), undefined)
})

test("private casual tables are hidden from the lobby and joinable by code", () => {
    const host = player(600, "Host")
    const game = createGame({
        user: host,
        timeControl: "rapid",
        isPublic: false,
        preferredColor: "white",
        privateTable: true,
    })

    assert.ok(game.joinCode)
    assert.equal(
        serializeLobby().some((entry) => entry.id === game.id),
        false,
    )

    const stranger = player(601, "Guest")

    // The room id is not enough: the URL must not leak the private table.
    assert.equal(joinGame(game.id, stranger).error, "private_game")

    const result = joinGameByCode(game.joinCode.toLowerCase(), stranger)

    assert.equal(result.joined, true)
    assert.equal(result.game.status, "playing")
})

test("a casual table with a rating window rejects an opponent far outside it", () => {
    const game = createGame({
        user: ratedPlayer(700, "Host", "rapid", 1000),
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
        ratingWindow: 100,
    })

    const result = joinGame(game.id, ratedPlayer(701, "Longe", "rapid", 1400))

    assert.equal(result.error, "outside_rating_window")

    const near = joinGame(game.id, ratedPlayer(702, "Perto", "rapid", 1060))

    assert.equal(near.joined, true)
})

test("guests use a neutral provisional rating for casual windows", () => {
    const guestHost = { id: "guest-host", name: "Convidado-Host", guest: true }
    const game = createGame({
        user: guestHost,
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
        ratingWindow: 100,
    })

    assert.equal(game.creatorRating, 1000)

    const far = joinGame(game.id, ratedPlayer(801, "Longe", "rapid", 1400))

    assert.equal(far.error, "outside_rating_window")

    const near = joinGame(game.id, ratedPlayer(802, "Perto", "rapid", 1050))

    assert.equal(near.joined, true)
})

test("a guest cannot join a casual table far outside its rating window", () => {
    const game = createGame({
        user: ratedPlayer(810, "Host", "rapid", 1500),
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
        ratingWindow: 100,
    })

    const result = joinGame(game.id, {
        id: "guest-near",
        name: "Convidado",
        guest: true,
    })

    assert.equal(result.error, "outside_rating_window")
})
