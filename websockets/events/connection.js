import {
    addUser,
    getUserCount,
    getUserSocketCount,
    removeUser,
} from '../state/connection.js'
import {
    markUserConnected,
    markUserDisconnected,
    removeWaitingRankedGamesFor,
    serializeGame,
} from '../state/game.js'
import { authenticateIdentity } from '../services/auth.js'

const room = (gameID) => `game-${gameID}`

const emitPresence = (io, games) => {
    for (const game of games) {
        io.to(room(game.id)).emit('game-change', serializeGame(game))
    }
}

export const handleConnectionEvents = (io, socket) => {
    let identificationVersion = 0

    const leaveGameRooms = () => {
        for (const room of [...socket.rooms]) {
            if (room.startsWith('game-')) socket.leave(room)
        }
    }

    /**
     * A player may have several tabs open, so the abandonment timer and the
     * ranked queue cleanup only start when the last socket leaves.
     */
    const markGoneIfLastSocket = () => {
        const user = removeUser(socket.id)

        if (user && getUserSocketCount(user.id) === 0) {
            removeWaitingRankedGamesFor(user.id)
            emitPresence(io, markUserDisconnected(user.id))
            console.log(`[Connection] ${user.name} is offline`)
        }

        return user
    }

    socket.on('echo', (message) => {
        socket.emit('echo', message)
    })

    socket.on('join', async (payload = {}, ack) => {
        const attempt = ++identificationVersion

        removeUser(socket.id)
        leaveGameRooms()

        try {
            const verified = await authenticateIdentity(payload)

            if (attempt !== identificationVersion || socket.disconnected) {
                if (typeof ack === 'function') ack({ ok: false, error: 'identification_superseded' })
                return
            }

            const user = addUser(socket, verified.identity)

            if (user === null) {
                const failure = {
                    code: 'invalid_identity',
                    message: 'Não foi possível identificar o jogador.',
                }

                socket.emit('game-error', failure)

                if (typeof ack === 'function') ack({ ok: false, ...failure })
                return
            }

            if (typeof ack === 'function') {
                ack({ ok: true, identity: user, guestToken: verified.guestToken })
            }

            // Reconnecting inside the grace window cancels the abandonment.
            emitPresence(io, markUserConnected(user.id))
            console.log(`[Connection] ${user.name} identified; ${getUserCount()} users online`)
        } catch (error) {
            if (attempt !== identificationVersion || socket.disconnected) return

            const failure = {
                code: error.code || 'authentication_failed',
                message: error.message || 'Não foi possível identificar o jogador.',
            }

            socket.emit('game-error', failure)

            if (typeof ack === 'function') ack({ ok: false, error: failure.code, message: failure.message })
        }
    })

    socket.on('leave', () => {
        identificationVersion++
        markGoneIfLastSocket()
        leaveGameRooms()
    })

    socket.on('disconnect', (reason) => {
        identificationVersion++
        markGoneIfLastSocket()
        console.log(`[Connection] Socket ${socket.id} disconnected: ${reason}`)
    })
}
