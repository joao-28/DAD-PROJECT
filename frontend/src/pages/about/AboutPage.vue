<script setup>
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ref, onMounted, inject } from 'vue'
import { RouterLink } from 'vue-router'
import { useSocketStore } from '@/stores/socket'

const socket = inject('socket')
const socketStore = useSocketStore()
const apiBaseURL = inject('apiBaseURL')
const api = ref({})
const apiErrorMessage = ref('')
const received = ref('')
const message = ref('Hello from VueJS')

const sendMsg = () => {
    socket.emit('echo', message.value)
}

socket.on('echo', msg => received.value = msg)

onMounted(async () => {
    const url = `${apiBaseURL}/metadata`
    try
    {
        const response = await fetch(url, {
            method: 'GET',
            headers: {
                'Accept': 'application/json'
            }
        })
        const responseData = await response.json()
        if (response.ok) {
            api.value = responseData
        } else {
            apiErrorMessage.value = responseData.message
        }
    }
    catch (e) {
        apiErrorMessage.value = e.message
    }
})
</script>

<template>
<div class="min-h-screen bg-background py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-4xl mx-auto space-y-8">

    <div class="text-center space-y-2">
        <h1 class="text-4xl font-bold text-foreground tracking-tight">
        Checkers Game
        </h1>
        <p class="text-lg text-muted-foreground">
        Distributed Application Development - 2026/27
        </p>
    </div>

    <div class="bg-card rounded-lg shadow-sm border border-border p-6">
        <p class="text-foreground/80 leading-relaxed">
        Online multiplayer checkers platform built with a
        <span class="font-semibold text-red-600">Laravel</span> REST API,
        a <span class="font-semibold text-[#4F7A35]">Socket.IO</span> WebSocket server
        and a <span class="font-semibold text-emerald-600">VueJS</span> single-page application.
        </p>
    </div>

    <section class="bg-card rounded-lg shadow-sm border border-border overflow-hidden">
        <div class="bg-gradient-to-r from-emerald-500 to-emerald-600 px-6 py-4">
        <h3 class="text-xl font-semibold text-white flex items-center gap-2">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
            </svg>
            REST API
        </h3>
        </div>
        <div class="p-6 space-y-4">
        <div v-if="apiErrorMessage" class="flex items-center justify-between py-3 border-b border-border">
            <span class="text-sm font-medium text-red-600">{{ apiErrorMessage }}</span>
        </div>

        <div class="flex items-center justify-between py-3 border-b border-border">
            <span class="text-sm font-medium text-muted-foreground">API Name</span>
            <span class="text-base font-semibold text-foreground bg-muted px-3 py-1 rounded-md">
            {{ api.name }}
            </span>
        </div>
        <div class="flex items-center justify-between py-3">
            <span class="text-sm font-medium text-muted-foreground">API Version</span>
            <span
            class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-emerald-100 text-emerald-800">
            v{{ api.version }}
            </span>
        </div>
        </div>
    </section>

    <section class="bg-card rounded-lg shadow-sm border border-border overflow-hidden">
        <div class="bg-gradient-to-r from-[#6E9B4E] to-[#4F7A35] px-6 py-4">
        <h3 class="text-xl font-semibold text-white flex items-center gap-2">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0" />
            </svg>
            Web Socket
        </h3>
        </div>
        <div class="p-6 space-y-6">

        <div class="flex items-center justify-between py-3 border-b border-border">
            <span class="text-sm font-medium text-muted-foreground">Connection Status</span>
            <span :class="[
            'inline-flex items-center gap-2 px-3 py-1 rounded-full text-sm font-medium',
            socketStore.connected
                ? 'bg-green-100 text-green-800'
                : 'bg-red-100 text-red-800'
            ]">
            <span :class="[
                'w-2 h-2 rounded-full',
                socketStore.connected ? 'bg-green-500 animate-pulse' : 'bg-red-500'
            ]"></span>
            {{ socketStore.connected ? 'Connected' : 'Disconnected' }}
            </span>
        </div>

        <div class="space-y-4">
            <div>
            <label for="message" class="block text-sm font-medium text-foreground/80 mb-2">
                Send Message
            </label>
            <div class="flex gap-3">
                <Input id="message" v-model="message" type="text" placeholder="Type your message..." class="flex-1" />
                <Button type="button" @click="sendMsg">
                Send
                </Button>
            </div>
            </div>

            <div v-if="received" class="bg-muted border border-border rounded-lg p-4">
            <p class="text-xs font-medium text-muted-foreground mb-1">Received Message:</p>
            <p class="text-foreground font-medium">{{ received }}</p>
            </div>
        </div>
        </div>
    </section>

    <section class="bg-card rounded-lg shadow-sm border border-border overflow-hidden">
        <div class="bg-gradient-to-r from-amber-500 to-amber-600 px-6 py-4">
        <h3 class="text-xl font-semibold text-white flex items-center gap-2">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            </svg>
            Apoio
        </h3>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-4 p-6">
        <div>
            <p class="text-base font-semibold text-foreground">Encontraste um problema?</p>
            <p class="mt-1 text-sm text-muted-foreground">
            Reporta um bug para a equipa e ajuda-nos a melhorar a plataforma.
            </p>
        </div>
        <Button as-child class="bg-[#4F7A35] text-white hover:bg-[#3E6129]">
            <RouterLink to="/report-bug">Reportar um bug</RouterLink>
        </Button>
        </div>
    </section>
    </div>
</div>
</template>
