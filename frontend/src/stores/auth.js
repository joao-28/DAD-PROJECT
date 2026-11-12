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
    currentUser.value = response.data
    return response.data
  }

  const logout = async () => {
    await apiStore.postLogout()
    currentUser.value = undefined
  }

  return {
    currentUser,
    isLoggedIn,
    login,
    logout,
  }
})
