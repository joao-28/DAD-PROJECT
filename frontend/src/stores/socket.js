import { defineStore } from 'pinia'
import { computed, inject, ref, watch } from 'vue'
import { useAPIStore } from './api'
import { useAuthStore } from './auth'

// The guest identity is kept per browser tab so a refresh (or a Socket.IO
// reconnection) keeps the same player in the lobby, like Lab05 does.
const GUEST_KEY = 'damas.guest'

const createGuestIdentity = () => {
  const stored = sessionStorage.getItem(GUEST_KEY)

  if (stored) {
    try {
      const parsed = JSON.parse(stored)

      if (parsed?.id && parsed?.name) return parsed
    } catch {
      // Corrupted value: fall through and build a new one.
    }
  }

  const suffix = Math.random().toString(36).slice(2, 6).toUpperCase()
  const identity = {
    id: `guest-${suffix.toLowerCase()}${Date.now().toString(36)}`,
    name: `Convidado-${suffix}`,
    guest: true,
  }

  sessionStorage.setItem(GUEST_KEY, JSON.stringify(identity))

  return identity
}

export const useSocketStore = defineStore('socket', () => {
  const apiStore = useAPIStore()
  const authStore = useAuthStore()
  const socket = inject('socket')

  const connected = ref(false)
  const initialized = ref(false)
  const identity = ref(null)
  const lobby = ref([])
  const lastError = ref(null)

  const isGuest = computed(() => Boolean(identity.value?.guest))
  const isOnline = computed(() => connected.value && identity.value !== null)

  const resolveIdentity = () => {
    if (authStore.isLoggedIn) {
      const user = authStore.currentUser

      return {
        id: String(user.id),
        name: user.name,
        guest: false,
      }
    }

    return createGuestIdentity()
  }

  const identify = () => {
    const next = resolveIdentity()

    identity.value = next
    socket.emit('join', next)
    socket.emit('get-games')
  }

  const refreshLobby = () => {
    socket.emit('get-games')
  }

  const clearError = () => {
    lastError.value = null
  }

  const init = () => {
    if (initialized.value) return

    initialized.value = true

    // The handshake carries the Sanctum token. The server verifies it and
    // ignores any identity the browser sends through `join`.
    const applyAuth = () => {
      socket.auth = apiStore.token ? { token: apiStore.token } : {}
    }

    const hadToken = Boolean(socket.auth?.token)

    applyAuth()

    // The socket auto-connects before this store is initialised. If the user
    // logged in in the meantime, force a new handshake so the server sees the
    // token instead of keeping the original guest connection.
    if (socket.connected && !hadToken && apiStore.token) {
      socket.disconnect().connect()
    }

    socket.on('connect', () => {
      connected.value = true
      identify()
    })

    socket.on('disconnect', () => {
      connected.value = false
    })

    socket.on('games', (games) => {
      lobby.value = Array.isArray(games) ? games : []
    })

    socket.on('game-error', (error) => {
      lastError.value = error
    })

    // A login/logout changes the identity that the server knows about.
    watch(
      () => authStore.currentUser,
      () => identify(),
    )

    // A new token means a new handshake: reconnect so Socket.IO resends
    // `socket.auth` and the server can bind the verified user.
    watch(
      () => apiStore.token,
      () => {
        applyAuth()

        if (socket.connected) {
          socket.disconnect().connect()
        }
      },
    )

    if (socket.connected) {
      connected.value = true
      identify()
    }
  }

  return {
    socket,
    connected,
    initialized,
    identity,
    lobby,
    lastError,
    isGuest,
    isOnline,
    init,
    identify,
    refreshLobby,
    clearError,
  }
})
