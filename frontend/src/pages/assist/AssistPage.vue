<script setup>
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'
import FilterTabs from '@/components/FilterTabs.vue'
import { Button } from '@/components/ui/button'

const filters = ['Todas', 'Ranked', 'Torneios']
const filter = ref('Todas')

// Example data. Later it comes from the API.
const matches = [
  { id: 1, players: 'Ana_P (1588) vs Rui_M (1612)', type: 'Ranked', label: 'Ranked', viewers: 37 },
  { id: 2, players: 'Inês_C (1701) vs Pedro_S (1675)', type: 'Torneios', label: 'Taça de Inverno', viewers: 112 },
  { id: 3, players: 'Marta_F (1650) vs Hugo_A (1634)', type: 'Ranked', label: 'Ranked', viewers: 21 },
]

const visibleMatches = computed(() =>
  filter.value === 'Todas' ? matches : matches.filter((m) => m.type === filter.value),
)
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-5 p-5 sm:p-10">
    <h1 class="text-3xl font-extrabold">Partidas em direto</h1>

    <FilterTabs v-model="filter" :options="filters" />

    <article
      v-for="match in visibleMatches"
      :key="match.id"
      class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-white p-5"
    >
      <div>
        <h2 class="font-bold">{{ match.players }}</h2>
        <p class="text-sm text-muted-foreground">{{ match.label }} · {{ match.viewers }} a ver</p>
      </div>
      <Button as-child size="lg">
        <RouterLink to="/partida">Assistir</RouterLink>
      </Button>
    </article>
  </div>
</template>