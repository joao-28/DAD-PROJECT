import { addUser, getUserCount, removeUser } from '../state/connection.js'
import { authenticateIdentity } from '../services/auth.js'

export const handleConnectionEvents = (io, socket) => {
  let identificationVersion = 0

  const leaveGameRooms = () => {
    for (const room of [...socket.rooms]) {
      if (room.startsWith('game-')) socket.leave(room)
    }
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

      if (typeof ack === 'function') {
        ack({ ok: true, identity: user, guestToken: verified.guestToken })
      }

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
    removeUser(socket.id)
    leaveGameRooms()
  })

  socket.on('disconnect', (reason) => {
    identificationVersion++
    removeUser(socket.id)
    console.log(`[Connection] Socket ${socket.id} disconnected: ${reason}`)
  })
}
