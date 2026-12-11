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
    // While the handshake is being renegotiated there is no point in queuing
    // an identity; the `connect` handler identifies as soon as the new
    // authenticated connection is ready.
    if (!socket.connected) return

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
    let appliedToken = null

    const applyAuth = () => {
      appliedToken = apiStore.token ?? null
      socket.auth = appliedToken ? { token: appliedToken } : {}

      return appliedToken
    }

    // One handshake per identity change is enough. `active` is true while the
    // first connection is still being negotiated, so a token that arrives
    // mid-handshake also gets a fresh authenticated connection.
    const rehandshake = () => {
      if (socket.connected || socket.active) {
        socket.disconnect().connect()
      }
    }

    const initialToken = applyAuth()

    socket.on('connect', () => {
      connected.value = true
      identify()
    })

    socket.on('disconnect', () => {
      connected.value = false
    })

    // A token the API no longer accepts (expired, revoked or a reseeded
    // database) would make Socket.IO retry the same rejected handshake
    // forever. Drop it and continue as a guest instead of staying stuck.
    socket.on('connect_error', (error) => {
      if (error?.message !== 'unauthorized') return

      appliedToken = null
      socket.auth = {}
      apiStore.clearSession()
      authStore.currentUser = undefined

      console.warn('[Socket] Token rejeitado pelo servidor; a continuar como convidado.')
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
      () => apiStore.token ?? null,
      (token) => {
        if (token === appliedToken) return

        socket.auth = token ? { token } : {}
        appliedToken = token

        rehandshake()
      },
    )

    if (initialToken) {
      rehandshake()
    }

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
