<script setup>
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import InfoCard from '@/components/home/InfoCard.vue'

// Example data, to be replaced by API results later
const liveGames = [
  { label: 'Rui_M (1612) vs Ana_P (1588)', value: '37 a ver' },
  { label: 'Tiago_L (1490) vs Bot nível 3', value: 'casual' },
  { label: 'Inês_C (1701) vs Pedro_S (1675)', value: '112 a ver' },
]

const tournaments = [
  { label: 'Taça de Inverno · 8 jogadores', value: 'Entrada 10 Ð' },
  { label: 'Open de Leiria · 16 jogadores', value: 'Entrada 20 Ð' },
  { label: 'Semanal Blitz · 8 jogadores', value: 'Entrada 5 Ð' },
]

const ranking = [
  { label: '1. Ana_P', value: '1788' },
  { label: '2. Inês_C', value: '1701' },
  { label: '3. Pedro_S', value: '1675' },
]
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-10 p-5 sm:p-10">
    <section class="flex flex-wrap items-center gap-12">
      <div class="flex flex-[1_1_380px] flex-col gap-5">
        <h1 class="text-4xl font-extrabold leading-[1.05] sm:text-[52px]">
          Damas portuguesas, ao vivo.
        </h1>
        <p class="max-w-[460px] text-lg text-muted-foreground">
          Joga contra outros jogadores, treina com o bot ou assiste a partidas
          ranked e torneios em direto.
        </p>
        <div class="flex flex-wrap gap-3">
          <Button as-child size="lg">
            <RouterLink to="/partida?modo=casual">Jogo rápido</RouterLink>
          </Button>
          <Button as-child size="lg" variant="outline" class="border-foreground">
            <RouterLink to="/treino">Treino</RouterLink>
          </Button>
          <Button as-child size="lg" variant="outline" class="border-foreground">
            <RouterLink to="/partida?modo=ranked">Ranked</RouterLink>
          </Button>
        </div>
      </div>
      <div class="flex-[0_1_440px]">
        <Board />
      </div>
    </section>

    <section class="grid gap-5 grid-cols-[repeat(auto-fit,minmax(300px,1fr))]">
      <InfoCard title="Em direto" :rows="liveGames" />
      <InfoCard title="Torneios abertos" :rows="tournaments" />
      <InfoCard title="Ranking" :rows="ranking" />
    </section>
  </div>
</template>