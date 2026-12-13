import { defineStore } from 'pinia'
import { computed, inject, markRaw, ref, watch } from 'vue'
import { useAPIStore } from './api'

const GUEST_TOKEN_KEY = 'damas.guestToken'

export const useSocketStore = defineStore('socket', () => {
  const apiStore = useAPIStore()
  const socket = markRaw(inject('socket'))
  const guestStorage = sessionStorage
  const connected = ref(false)
  const initialized = ref(false)
  const identity = ref(null)
  const lobby = ref([])
  const lastError = ref(null)
  let identificationVersion = 0

  const isGuest = computed(() => Boolean(identity.value?.guest))
  const isOnline = computed(() => connected.value && identity.value !== null)

  const identify = () => {
    const attempt = ++identificationVersion
    identity.value = null
    lastError.value = null

    if (!socket.connected) return Promise.resolve(false)

    return new Promise((resolve) => {
      socket.timeout(7000).emit('join', {
        token: apiStore.token ?? null,
        guestToken: guestStorage.getItem(GUEST_TOKEN_KEY),
      }, (error, ack) => {
        if (attempt !== identificationVersion || !socket.connected) {
          resolve(false)
          return
        }

        if (error || !ack?.ok || !ack.identity?.id) {
          lastError.value = {
            code: ack?.error ?? 'identification_timeout',
            message: ack?.message ?? 'Não foi possível identificar o jogador.',
          }
          if (ack?.error === 'invalid_token') apiStore.clearToken()
          resolve(false)
          return
        }

        if (ack.guestToken) guestStorage.setItem(GUEST_TOKEN_KEY, ack.guestToken)

        identity.value = ack.identity
        socket.emit('get-games')
        resolve(true)
      })
    })
  }

  const refreshLobby = () => {
    if (socket.connected) socket.emit('get-games')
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
      identificationVersion++
      connected.value = false
      identity.value = null
    })

    socket.on('games', (games) => {
      lobby.value = Array.isArray(games) ? games : []
    })

    socket.on('game-error', (error) => {
      lastError.value = error
    })

    if (socket.connected) {
      connected.value = true
      identify()
    }
  }

  // Keep the watcher in the store scope so changing pages does not stop it.
  watch(
    () => apiStore.token,
    () => {
      if (initialized.value) identify()
    },
    { flush: 'sync' },
  )

  return {
    socket, connected, initialized, identity, lobby, lastError,
    isGuest, isOnline, init, identify, refreshLobby, clearError,
  }
})
