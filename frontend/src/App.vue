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
  <main class="mx-auto w-full max-w-[1280px] px-3 py-6 sm:px-6 sm:py-8">
    <div class="overflow-hidden rounded-2xl border bg-card/40 shadow-sm">
      <RouterView />
    </div>
  </main>
</template>
