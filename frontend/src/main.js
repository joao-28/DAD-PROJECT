import { createApp } from 'vue'
import { io } from 'socket.io-client'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'

// Same-origin by default. In development these paths are proxied by Vite
// (see vite.config.js); in the deployed platform they are routed by the ingress.
const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || '/api'
const SOCKET_URL = import.meta.env.VITE_SOCKET_URL || undefined

const app = createApp(App)

const socket = io(SOCKET_URL, { path: '/socket.io' })
app.provide('socket', socket)
app.provide('apiBaseURL', API_BASE_URL)

app.use(createPinia())

app.use(router)

app.mount('#app')
