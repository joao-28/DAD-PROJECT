<script setup>
import { onMounted } from 'vue'
import { RouterView } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import { Toaster } from '@/components/ui/sonner'
import { useSocketStore } from '@/stores/socket'
import { useGameStore } from '@/stores/game'
import ActiveGameBanner from '@/components/game/ActiveGameBanner.vue'
import 'vue-sonner/style.css'

const socketStore = useSocketStore()
const gameStore = useGameStore()

onMounted(() => {
  socketStore.init()
  gameStore.init()
})
</script>

<template>
  <Toaster />
  <AppHeader />
  <ActiveGameBanner />
  <main>
    <RouterView />
  </main>
</template>
