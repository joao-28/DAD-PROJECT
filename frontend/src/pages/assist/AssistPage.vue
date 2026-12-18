<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { Clock, Eye, RefreshCw, Tv } from '@lucide/vue'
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

const categoryClass = (game) => {
  const category = categoryFor(game)

  if (category === 'Torneios') return 'bg-amber-100 text-amber-800'
  if (category === 'Ranked') return 'bg-secondary text-primary'

  return 'bg-green-100 text-green-800'
}

const countFor = (entry) => {
  if (entry === 'Todas') return liveMatches.value.length

  return liveMatches.value.filter((game) => categoryFor(game) === entry).length
}

const visibleMatches = computed(() => {
  if (filter.value === 'Todas') return liveMatches.value

  return liveMatches.value.filter((game) => categoryFor(game) === filter.value)
})

const playerNames = (game) =>
  `${game.players?.white?.name ?? 'Brancas'} vs ${game.players?.black?.name ?? 'Pretas'}`

const initials = (name) =>
  String(name ?? '?')
    .split(/[\s_.-]+/)
    .filter(Boolean)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase() || '?'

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
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-3xl font-extrabold">
          <Eye class="size-7 text-primary" />
          Partidas em direto
        </h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Assiste a partidas públicas a decorrer. Podes ler o chat de espetadores;
          com sessão iniciada também podes conversar.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <span
          class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold"
          :class="
            socketStore.isOnline
              ? 'border-green-200 bg-green-50 text-green-700'
              : 'border-amber-200 bg-amber-50 text-amber-800'
          "
        >
          <span
            class="size-2 rounded-full"
            :class="socketStore.isOnline ? 'animate-pulse bg-green-600' : 'bg-amber-500'"
          ></span>
          {{ socketStore.isOnline ? 'Em direto' : 'A ligar…' }}
        </span>

        <Button
          variant="outline"
          class="border-foreground"
          :disabled="!socketStore.isOnline"
          @click="refresh"
        >
          <RefreshCw class="size-4" />
          Atualizar
        </Button>
      </div>
    </div>

    <p
      v-if="!socketStore.isOnline"
      class="mt-4 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3 text-sm font-semibold"
    >
      A ligar ao servidor de jogo…
    </p>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="entry in filters"
        :key="entry"
        type="button"
        class="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3.5 text-sm font-semibold transition-colors"
        :class="
          filter === entry
            ? 'border-primary bg-primary text-primary-foreground'
            : 'border-border bg-card hover:border-primary/50'
        "
        @click="filter = entry"
      >
        {{ entry }}
        <span
          class="rounded-full px-1.5 py-0.5 text-[11px] tabular-nums"
          :class="
            filter === entry
              ? 'bg-primary-foreground/20'
              : 'bg-muted text-muted-foreground'
          "
        >
          {{ countFor(entry) }}
        </span>
      </button>
    </div>

    <div
      v-if="socketStore.isOnline && visibleMatches.length === 0"
      class="mt-6 rounded-xl border border-dashed bg-card px-5 py-10 text-center"
    >
      <span class="mx-auto grid size-12 place-items-center rounded-full bg-secondary text-primary">
        <Tv class="size-6" />
      </span>
      <p class="mt-3 font-semibold">Não há partidas em direto para mostrar.</p>
      <p class="mt-1 text-sm text-muted-foreground">
        {{
          filter === 'Todas'
            ? 'Quando alguém começar uma partida pública, ela aparece aqui.'
            : 'Tenta outro filtro ou volta a tentar dentro de momentos.'
        }}
      </p>
    </div>

    <div v-else class="mt-6 grid gap-4 lg:grid-cols-2">
      <article
        v-for="match in visibleMatches"
        :key="match.id"
        class="flex flex-col rounded-xl border bg-card p-5 transition-shadow hover:shadow-sm"
      >
        <div class="flex items-start justify-between gap-3">
          <span
            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold"
            :class="categoryClass(match)"
          >
            <span class="size-1.5 rounded-full bg-current"></span>
            {{ categoryFor(match) }}
          </span>

          <span class="text-xs text-muted-foreground tabular-nums">
            {{ match.moves ?? 0 }} {{ (match.moves ?? 0) === 1 ? 'lance' : 'lances' }}
          </span>
        </div>

        <div class="mt-4 flex items-center justify-between gap-3">
          <div class="flex min-w-0 flex-1 items-center gap-2">
            <span class="grid size-9 shrink-0 place-items-center rounded-full border-2 border-[#E8F2D8] bg-[#F8FCF4] text-xs font-bold text-[#1F2A1B]">
              {{ initials(match.players?.white?.name) }}
            </span>
            <span class="truncate text-sm font-bold">
              {{ match.players?.white?.name ?? 'Brancas' }}
            </span>
          </div>

          <span class="rounded-full border bg-background px-2 py-0.5 text-[10px] font-bold text-muted-foreground">
            VS
          </span>

          <div class="flex min-w-0 flex-1 items-center justify-end gap-2 text-right">
            <span class="truncate text-sm font-bold">
              {{ match.players?.black?.name ?? 'Pretas' }}
            </span>
            <span class="grid size-9 shrink-0 place-items-center rounded-full border-2 border-[#3A3A3A] bg-[#2A2A2A] text-xs font-bold text-white">
              {{ initials(match.players?.black?.name) }}
            </span>
          </div>
        </div>

        <p class="sr-only">{{ playerNames(match) }}</p>

        <div class="mt-4 flex items-center justify-between gap-3 border-t pt-3">
          <span class="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
            <Clock class="size-3.5" />
            {{ timeControlLabel(match.timeControl) }}
          </span>

          <Button as-child size="sm">
            <RouterLink :to="{ path: `/game/${match.id}`, query: { spectator: '1' } }">
              <Eye class="size-4" />
              Assistir
            </RouterLink>
          </Button>
        </div>
      </article>
    </div>
  </div>
</template>
