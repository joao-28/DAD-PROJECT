<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import FilterTabs from '@/components/FilterTabs.vue'
import { Button } from '@/components/ui/button'
import { useSocketStore } from '@/stores/socket'
import { timeControlLabel } from '@/stores/game'

const socketStore = useSocketStore()

const filters = ['Todas', 'Casual', 'Ranked', 'Torneios']
const filter = ref('Todas')
let refreshId = null

const liveMatches = computed(() =>
  socketStore.lobby.filter(
    (game) =>
      game.status === 'playing' &&
      game.isPublic &&
      !game.private &&
      game.players?.white &&
      game.players?.black,
  ),
)

const categoryFor = (game) => {
  if (game.mode === 'tournament') return 'Torneios'
  if (game.mode === 'ranked' || game.rated) return 'Ranked'

  return 'Casual'
}

const visibleMatches = computed(() => {
  if (filter.value === 'Todas') return liveMatches.value

  return liveMatches.value.filter((game) => categoryFor(game) === filter.value)
})

const playerNames = (game) =>
  `${game.players?.white?.name ?? 'Brancas'} vs ${game.players?.black?.name ?? 'Pretas'}`

const refresh = () => socketStore.refreshLobby()

onMounted(() => {
  socketStore.init()
  refresh()
  refreshId = setInterval(refresh, 10000)
})

onUnmounted(() => {
  if (refreshId !== null) clearInterval(refreshId)
})
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-5 p-5 sm:p-10">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Partidas em direto</h1>
        <p class="mt-2 text-muted-foreground">
          Assiste a partidas públicas a decorrer. Podes ler o chat de espetadores;
          com sessão iniciada também podes conversar.
        </p>
      </div>

      <Button variant="outline" class="border-foreground" :disabled="!socketStore.isOnline" @click="refresh">
        Atualizar
      </Button>
    </div>

    <p
      v-if="!socketStore.isOnline"
      class="rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3 text-sm font-semibold"
    >
      A ligar ao servidor de jogo…
    </p>

    <FilterTabs v-model="filter" :options="filters" />

    <div
      v-if="socketStore.isOnline && visibleMatches.length === 0"
      class="rounded-xl border bg-card px-5 py-10 text-center text-muted-foreground"
    >
      <p class="font-semibold text-foreground">Não há partidas em direto para mostrar.</p>
      <p class="mt-1 text-sm">
        {{
          filter === 'Todas'
            ? 'Quando alguém começar uma partida pública, ela aparece aqui.'
            : 'Tenta outro filtro ou volta a tentar dentro de momentos.'
        }}
      </p>
    </div>

    <article
      v-for="match in visibleMatches"
      :key="match.id"
      class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-5"
    >
      <div class="min-w-0">
        <h2 class="flex flex-wrap items-center gap-2 font-bold">
          <span class="truncate">{{ playerNames(match) }}</span>
          <span class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary">
            {{ categoryFor(match) }}
          </span>
        </h2>
        <p class="mt-1 text-sm text-muted-foreground">
          {{ timeControlLabel(match.timeControl) }} ·
          {{ match.moves ?? 0 }} {{ (match.moves ?? 0) === 1 ? 'lance' : 'lances' }}
        </p>
      </div>
      <Button as-child size="lg">
        <RouterLink :to="{ path: `/game/${match.id}`, query: { spectator: '1' } }">
          Assistir
        </RouterLink>
      </Button>
    </article>
  </div>
</template>
