<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import PlayerBar from '@/components/game/PlayerBar.vue'
import InfoCard from '@/components/home/InfoCard.vue'

const route = useRoute()
const isRanked = computed(() => route.query.modo === 'ranked')
const gameLabel = computed(() => (isRanked.value ? 'Partida ranked' : 'Partida casual'))
const gameDetails = computed(() =>
  isRanked.value
    ? 'Só rating · 37 a assistir'
    : 'Sem entrada · Joga por diversão · 37 a assistir',
)

// Example data, to be replaced by the WebSocket server later
const opponent = { name: 'Ana_P', rating: 1588, time: '04:32' }
const me = { name: 'Rui_M', rating: 1612, time: '05:10' }
const mandatoryCapture = '18x11'

const moves = [
  { label: '1. 9-13', value: '21-17' },
  { label: '2. 5-9', value: '23-19' },
  { label: '3. 13-18', value: '22x13' },
]
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-wrap items-start gap-8 p-5 sm:p-10">
    <div class="min-w-0 flex-[0_1_560px]">
      <PlayerBar v-bind="opponent" />
      <Board player-color="white" class="!my-1" />
      <PlayerBar v-bind="me" />
    </div>

    <aside class="flex max-w-[360px] flex-[1_1_300px] flex-col gap-4">
      <section class="rounded-xl border bg-card p-5">
        <h2 class="mb-2 text-base font-bold">{{ gameLabel }}</h2>
        <p class="text-sm text-muted-foreground">
          {{ gameDetails }}
        </p>
      </section>

      <div
        v-if="mandatoryCapture"
        role="status"
        class="rounded-xl border border-[#A9C98A] bg-[#F0F8E8] px-4 py-3.5 text-sm font-semibold text-[#2F4A22]"
      >
        Captura obrigatória: {{ mandatoryCapture }}
      </div>

      <InfoCard title="Jogadas" :rows="moves" />

      <div class="flex flex-wrap gap-3">
        <Button size="lg" variant="outline" class="border-foreground">
          Propor empate
        </Button>
        <Button size="lg" variant="outline" class="border-foreground">
          Desistir
        </Button>
      </div>
    </aside>
  </div>
</template>