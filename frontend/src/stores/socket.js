import { defineStore } from 'pinia'
import { computed, inject, ref, watch } from 'vue'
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
