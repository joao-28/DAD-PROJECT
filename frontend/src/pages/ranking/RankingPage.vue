<script setup>
import { computed, ref } from 'vue'
import FilterTabs from '@/components/FilterTabs.vue'

const modes = ['Blitz', 'Rápido', 'Clássico']
const mode = ref('Rápido')
const myName = 'Rui_M'

// Example data. Later it comes from the API.
const rankings = {
  Blitz: [
    { name: 'Pedro_S', rating: 1760, rd: 50, games: 320, wins: 60 },
    { name: 'Rui_M', rating: 1655, rd: 47, games: 210, wins: 54 },
    { name: 'Ana_P', rating: 1640, rd: 55, games: 150, wins: 57 },
  ],
  Rápido: [
    { name: 'Ana_P', rating: 1788, rd: 45, games: 214, wins: 62 },
    { name: 'Inês_C', rating: 1701, rd: 52, games: 187, wins: 58 },
    { name: 'Pedro_S', rating: 1675, rd: 48, games: 201, wins: 55 },
    { name: 'Marta_F', rating: 1650, rd: 60, games: 98, wins: 57 },
    { name: 'Hugo_A', rating: 1634, rd: 55, games: 133, wins: 51 },
    { name: 'Sofia_R', rating: 1622, rd: 58, games: 120, wins: 53 },
    { name: 'Rui_M', rating: 1612, rd: 41, games: 176, wins: 50 },
    { name: 'Tiago_L', rating: 1490, rd: 70, games: 64, wins: 46 },
  ],
  Clássico: [
    { name: 'Inês_C', rating: 1722, rd: 62, games: 90, wins: 61 },
    { name: 'Marta_F', rating: 1690, rd: 66, games: 74, wins: 55 },
    { name: 'Rui_M', rating: 1580, rd: 72, games: 40, wins: 48 },
  ],
}

const players = computed(() => rankings[mode.value])
const myIndex = computed(() => players.value.findIndex((p) => p.name === myName))
const me = computed(() => players.value[myIndex.value])
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-5 p-5 sm:p-10">
    <h1 class="text-3xl font-extrabold">Ranking</h1>

    <FilterTabs v-model="mode" :options="modes" />

    <section class="rounded-xl border bg-white p-5">
      <h2 class="mb-2 text-base font-bold">Top {{ players.length }} · {{ mode }}</h2>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm whitespace-nowrap">
          <thead class="text-muted-foreground">
            <tr>
              <th class="py-2 pr-3">#</th>
              <th class="py-2 pr-3">Jogador</th>
              <th class="py-2 pr-3">Rating (±RD)</th>
              <th class="py-2 pr-3">Jogos</th>
              <th class="py-2">Vitórias</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(player, index) in players"
              :key="player.name"
              class="border-t"
              :class="{ 'font-bold': player.name === myName }"
            >
              <td class="py-2.5 pr-3">{{ index + 1 }}.º</td>
              <td class="py-2.5 pr-3">{{ player.name }}</td>
              <td class="py-2.5 pr-3 tabular-nums">{{ player.rating }} ±{{ player.rd }}</td>
              <td class="py-2.5 pr-3 tabular-nums">{{ player.games }}</td>
              <td class="py-2.5 tabular-nums">{{ player.wins }}%</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <p v-if="me" class="text-sm text-muted-foreground">
      A tua posição · {{ myIndex + 1 }}.º · {{ mode }} {{ me.rating }} ±{{ me.rd }}.
      Um ± alto indica rating ainda provisório.
    </p>
  </div>
</template>