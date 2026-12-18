import test from "node:test"
import assert from "node:assert/strict"

import {
    CHAT_MAX_MESSAGES,
    addChatMessage,
    chatHistoryFor,
    createGame,
    findActiveGameForUser,
    joinGame,
} from "../state/game.js"

const player = (id, name) => ({ id: String(id), name, guest: false })
const guest = (id, name = "Convidado") => ({ id: String(id), name, guest: true })

const createPlayingGame = (hostID = 1200) => {
    const host = player(hostID, "Host")
    const guestPlayer = player(hostID + 1, "Oponente")
    const game = createGame({
        user: host,
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
    })

    joinGame(game.id, guestPlayer)

    return { game, host, guestPlayer }
}

test("players and spectators have separate chat rooms", () => {
    const { game, host, guestPlayer } = createPlayingGame()
    const spectator = player(1300, "Espectador")

    const playerMessage = addChatMessage(game, host, "  Boa sorte!  ")

    assert.equal(playerMessage.channel, "players")
    assert.equal(playerMessage.message.message, "Boa sorte!")
    assert.equal(playerMessage.message.user.name, "Host")

    const spectatorMessage = addChatMessage(game, spectator, "Grande jogada")

    assert.equal(spectatorMessage.channel, "spectators")

    const playerView = chatHistoryFor(game, host)
    const otherPlayerView = chatHistoryFor(game, guestPlayer)
    const spectatorView = chatHistoryFor(game, spectator)

    assert.equal(playerView.channel, "players")
    assert.deepEqual(playerView.messages.map((entry) => entry.message), ["Boa sorte!"])
    assert.deepEqual(otherPlayerView.messages.map((entry) => entry.message), ["Boa sorte!"])
    assert.equal(spectatorView.channel, "spectators")
    assert.deepEqual(spectatorView.messages.map((entry) => entry.message), ["Grande jogada"])
})

test("guests can watch but cannot send chat messages", () => {
    const { game } = createPlayingGame()
    const watcher = guest("guest-chat-1")

    const result = addChatMessage(game, watcher, "Olá")

    assert.equal(result.error, "login_required")

    const history = chatHistoryFor(game, watcher)

    assert.equal(history.channel, "spectators")
    assert.deepEqual(history.messages, [])
})

test("empty and overly long messages are rejected", () => {
    const { game, host } = createPlayingGame()

    assert.equal(addChatMessage(game, host, "   ").error, "empty_message")
    assert.equal(addChatMessage(game, host, "a".repeat(301)).error, "message_too_long")
    assert.equal(addChatMessage(game, host, "a".repeat(300)).channel, "players")
})

test("private games do not expose a spectator chat", () => {
    const host = player(1400, "Privado")
    const game = createGame({
        user: host,
        timeControl: "rapid",
        isPublic: false,
        preferredColor: "white",
        privateTable: true,
    })
    const outsider = player(1401, "Fora")

    assert.equal(addChatMessage(game, outsider, "Oi").error, "game_not_public")
    assert.equal(chatHistoryFor(game, outsider).error, "game_not_public")
})

test("chat history keeps only the most recent messages", () => {
    const { game, host } = createPlayingGame()

    for (let index = 0; index < CHAT_MAX_MESSAGES + 5; index++) {
        addChatMessage(game, host, `Mensagem ${index}`)
    }

    const history = chatHistoryFor(game, host)

    assert.equal(history.messages.length, CHAT_MAX_MESSAGES)
    assert.equal(history.messages[0].message, "Mensagem 5")
    assert.equal(history.messages.at(-1).message, `Mensagem ${CHAT_MAX_MESSAGES + 4}`)
})

test("a player can find both active and waiting games to resume", () => {
    const waiting = createGame({
        user: player(1500, "À espera"),
        timeControl: "rapid",
        isPublic: true,
        preferredColor: "white",
    })

    assert.equal(findActiveGameForUser(waiting.player1)?.id, waiting.id)

    const { game, host } = createPlayingGame(1510)
    const found = findActiveGameForUser(host)

    assert.equal(found.status, "playing")
    assert.equal(found.id, game.id)
    assert.equal(findActiveGameForUser(player(1599, "Sem jogo")), undefined)
})
