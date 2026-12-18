import { randomUUID } from 'node:crypto'
import {
    createRemoteGame,
    finishRemoteGame,
    isRegisteredID,
} from './api.js'

const canPersist = (game) =>
    isRegisteredID(game.white?.id) &&
    isRegisteredID(game.black?.id)

export const registerRemoteGame = async (game) => {
    if (!canPersist(game)) return null

    if (isRegisteredID(game.dbGameID)) {
        return game.dbGameID
    }

    if (game.registration) {
        return game.registration
    }

    game.persistenceKey ??= randomUUID()

    game.registration = createRemoteGame({
        whitePlayerID: game.white.id,
        blackPlayerID: game.black.id,
        timeControl: game.timeControl,
        isRated: Boolean(game.rated),
        isPublic: game.isPublic,
        externalID: game.persistenceKey,
    })
        .then((id) => {
            game.dbGameID = id
            return id
        })
        .finally(() => {
            game.registration = null
        })

    return game.registration
}

export const persistFinishedGame = async (game) => {
    if (
        game.status !== 'finished' ||
        game.settled ||
        game.persisting
    ) {
        return false
    }

    if (Date.now() < (game.nextPersistenceAttemptAt ?? 0)) {
        return false
    }

    if (!canPersist(game)) {
        game.settled = true
        return true
    }

    game.persisting = true

    try {
        const gameID = await registerRemoteGame(game)

        await finishRemoteGame({
            gameID,
            result: game.result,
            reason: game.resultReason,
            startedAt: game.startedAt,
            finishedAt: game.finishedAt,
            moves: game.moves,
        })

        game.settled = true
        game.persistenceError = null
        game.persistenceAttempts = 0

        return true
    } catch (error) {
        game.persistenceAttempts =
            (game.persistenceAttempts ?? 0) + 1

        game.persistenceError = error.message

        const delay = Math.min(
            60_000,
            1000 * 2 ** Math.min(game.persistenceAttempts, 6),
        )

        game.nextPersistenceAttemptAt = Date.now() + delay

        console.error(
            `[Persistence] Game ${game.id}: ${error.message} ` +
            `Retrying in ${delay / 1000}s.`,
        )

        return false
    } finally {
        game.persisting = false
    }
}