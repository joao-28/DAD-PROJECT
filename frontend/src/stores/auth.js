import { defineStore } from 'pinia'
import { ref, computed, watch } from 'vue'
import { useAPIStore } from './api'
import { useThemeStore } from './theme'

export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()
  const themeStore = useThemeStore()
  const currentUser = ref(undefined)
  const actingAsPlayer = ref(false)

  watch(
    () => apiStore.token,
    (token) => {
      if (!token) {
        currentUser.value = undefined
        actingAsPlayer.value = false
        themeStore.resetSelections()
      }
    },
    { flush: 'sync' },
  )

  const isLoggedIn = computed(() => { //computed means: a value that is derived from other reactive values and will automatically update when those values change
    return currentUser.value !== undefined
  })

  const isActualAdmin = computed(() => currentUser.value?.role === 'admin')

  // Admin-only screens and shortcuts are hidden while the administrator is
  // acting as a regular player.
  const isAdmin = computed(() => isActualAdmin.value && !actingAsPlayer.value)

  const actAsPlayer = () => {
    if (isActualAdmin.value) {
      actingAsPlayer.value = true
    }
  }

  const actAsAdmin = () => {
    actingAsPlayer.value = false
  }

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    const token = apiStore.token
    const response = await apiStore.getAuthUser()
    if (!token || apiStore.token !== token) return undefined
    // API single resources are wrapped in Laravel's `data` envelope.
    const user = response.data.data ?? response.data
    actingAsPlayer.value = false
    currentUser.value = user
    return user
  }

  const logout = async () => {
    try {
      await apiStore.postLogout()
    } finally {
      apiStore.clearToken()
      actingAsPlayer.value = false
      currentUser.value = undefined
      themeStore.resetSelections()
    }
  }

  const register = async (payload) => {
    const user = await apiStore.postRegister(payload)
    actingAsPlayer.value = false
    currentUser.value = user
    return user
  }

  return {
    currentUser,
    isLoggedIn,
    isActualAdmin,
    isAdmin,
    actingAsPlayer,
    actAsPlayer,
    actAsAdmin,
    login,
    logout,
    register,
  }
})
