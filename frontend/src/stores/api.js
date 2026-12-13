import { defineStore } from 'pinia'
import axios from 'axios'
import { ref, inject } from 'vue'

export const useAPIStore = defineStore('api', () => {
  const API_BASE_URL = inject('apiBaseURL')
  const token = ref()

  const clearToken = () => {
    token.value = undefined
    delete axios.defaults.headers.common['Authorization']
  }

  const postLogin = async (credentials) => {
    const response = await axios.post(`${API_BASE_URL}/login`, credentials)
    token.value = response.data.token
    axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`
  }

  const postLogout = async () => {
    try {
      await axios.post(`${API_BASE_URL}/logout`)
    } finally {
      clearToken()
    }
  }

  const postRegister = async (payload) => {
    const response = await axios.post(`${API_BASE_URL}/register`, payload)
    token.value = response.data.token
    axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`
    return response.data.user
  }

  const getAuthUser = () => {
    return axios.get(`${API_BASE_URL}/users/me`)
  }

  return {
    token,
    clearToken,
    postLogin,
    postLogout,
    postRegister,
    getAuthUser,
  }
})
