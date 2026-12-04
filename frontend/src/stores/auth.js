import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { useAPIStore } from './api'

export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()
  const currentUser = ref(undefined)

  const isLoggedIn = computed(() => { //computed means: a value that is derived from other reactive values and will automatically update when those values change
    return currentUser.value !== undefined
  })

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    const response = await apiStore.getAuthUser()
    // API single resources are wrapped in Laravel's `data` envelope.
    const user = response.data.data ?? response.data
    currentUser.value = user
    return user
  }

  const logout = async () => {
    await apiStore.postLogout()
    currentUser.value = undefined
  }

  const register = async (payload) => {
    const user = await apiStore.postRegister(payload)
    currentUser.value = user
    return user
  }

  return {
    currentUser,
    isLoggedIn,
    login,
    logout,
    register,
  }
})
