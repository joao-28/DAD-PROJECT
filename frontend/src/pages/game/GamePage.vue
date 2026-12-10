<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import MatchLayout from '@/components/game/MatchLayout.vue'
import PlayerBar from '@/components/game/PlayerBar.vue'
import InfoCard from '@/components/home/InfoCard.vue'

const route = useRoute()
const isRanked = computed(() => route.query.mode === 'ranked')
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
  <MatchLayout :title="gameLabel" :details="gameDetails">
    <template #board>
      <PlayerBar v-bind="opponent" />
      <Board player-color="white" class="!my-1" />
      <PlayerBar v-bind="me" />
    </template>

    <template #notice>
      <div
        v-if="mandatoryCapture"
        role="status"
        class="rounded-xl border border-[#A9C98A] bg-[#F0F8E8] px-4 py-3.5 text-sm font-semibold text-[#2F4A22]"
      >
        Captura obrigatória: {{ mandatoryCapture }}
      </div>
    </template>

    <InfoCard title="Jogadas" :rows="moves" />

    <div class="flex flex-wrap gap-3">
      <Button size="lg" variant="outline" class="border-foreground">
        Propor empate
      </Button>
      <Button size="lg" variant="outline" class="border-foreground">
        Desistir
      </Button>
    </div>
  </MatchLayout>
</template>
