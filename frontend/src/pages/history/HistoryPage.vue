<script setup>
import { computed, inject, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { fetchMyGames } from '@/lib/matchHistory'
import {
  ArrowDownRight,
  ArrowUpRight,
  CalendarDays,
  ChevronRight,
  Clock,
  History,
  Minus,
  RefreshCw,
} from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'

const apiBaseURL = inject('apiBaseURL', '/api')
const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()

const games = ref([])
const loading = ref(false)
const error = ref(null)
const filter = ref('all')
const lastPage = ref(1)
let requestVersion = 0
let controller = null

const page = computed(() => {
  const value = Number(route.query.page ?? 1)
  return Number.isSafeInteger(value) && value > 0 ? value : 1
})

const goToPage = (value) => {
  const target = Math.max(1, Math.min(lastPage.value, value))
  if (target === page.value) return

  return router.push({
    name: 'history',
    query: { ...route.query, page: target },
  })
}

const filters = [
  { id: 'all', label: 'Todas' },
  { id: 'win', label: 'Vitórias' },
  { id: 'draw', label: 'Empates' },
  { id: 'loss', label: 'Derrotas' },
]

const myID = computed(() => String(authStore.currentUser?.id ?? ''))

const load = async () => {
  const version = ++requestVersion
  controller?.abort()
  games.value = []
  lastPage.value = 1
  error.value = null
  loading.value = false

  if (!authStore.isLoggedIn) return

  const request = new AbortController()
  controller = request
  loading.value = true

  try {
    const result = await fetchMyGames(apiBaseURL, page.value, request.signal)
    if (version !== requestVersion) return

    lastPage.value = Math.max(1, Number(result.lastPage) || 1)

    if (page.value > lastPage.value) {
      await goToPage(lastPage.value)
      return
    }

    games.value = result.games
  } catch (failure) {
    if (version !== requestVersion || request.signal.aborted) return

    error.value =
      failure.response?.status === 401
        ? 'A sessão expirou. Inicia sessão novamente.'
        : 'Não foi possível carregar o histórico.'
  } finally {
    if (version === requestVersion) loading.value = false
  }
}

const opponent = (game) => {
  return String(game.white_player?.id) === myID.value
    ? game.black_player
    : game.white_player
}

const outcomeKey = (game) => {
  if (game.result === 'draw') return 'draw'

  const iAmWhite = String(game.white_player?.id) === myID.value
  const won = (game.result === 'white' && iAmWhite) || (game.result === 'black' && !iAmWhite)

  return won ? 'win' : 'loss'
}

const outcome = (game) => {
  const key = outcomeKey(game)

  if (key === 'draw') {
    return {
      key,
      label: 'Empate',
      tone: 'text-amber-700',
      badge: 'bg-amber-100 text-amber-800',
      iconBox: 'bg-amber-100 text-amber-700',
      icon: Minus,
    }
  }

  if (key === 'win') {
    return {
      key,
      label: 'Vitória',
      tone: 'text-green-700',
      badge: 'bg-green-100 text-green-800',
      iconBox: 'bg-green-100 text-green-700',
      icon: ArrowUpRight,
    }
  }

  return {
    key,
    label: 'Derrota',
    tone: 'text-red-700',
    badge: 'bg-red-100 text-red-800',
    iconBox: 'bg-red-100 text-red-700',
    icon: ArrowDownRight,
  }
}

const counts = computed(() => {
  const base = { all: games.value.length, win: 0, draw: 0, loss: 0 }

  for (const game of games.value) {
    base[outcomeKey(game)] += 1
  }

  return base
})

const filteredGames = computed(() => {
  if (filter.value === 'all') return games.value

  return games.value.filter((game) => outcomeKey(game) === filter.value)
})

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value))
}

const ratingDelta = (game) => {
  const delta = game?.rating_delta

  return typeof delta === 'number' && Number.isFinite(delta) ? delta : null
}

const formatRatingDelta = (delta) => `${delta > 0 ? '+' : ''}${delta}`

const ratingTone = (delta) => {
  if (delta > 0) return 'bg-green-100 text-green-800'
  if (delta < 0) return 'bg-red-100 text-red-800'

  return 'bg-muted text-muted-foreground'
}

const reasonLabel = (reason) => {
  const labels = {
    capture_all: 'todas as peças capturadas',
    blocked: 'sem jogadas legais',
    resign: 'desistência',
    timeout: 'tempo esgotado',
    agreement: 'acordo mútuo',
    abandonment: 'abandono',
    forca: 'regra da forçada',
    threefold_repetition: 'repetição de posição',
    twenty_moves: 'regra dos 20 lances',
  }

  return labels[reason] ?? null
}

watch(
  [page, () => authStore.currentUser?.id, () => authStore.isLoggedIn],
  load,
  { immediate: true },
)

onUnmounted(() => {
  requestVersion++
  controller?.abort()
})
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-3xl font-extrabold">
          <History class="size-7 text-primary" />
          Histórico
        </h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Partidas terminadas em que participaste. Abre uma partida para rever os lances.
        </p>
      </div>

      <Button
        v-if="authStore.isLoggedIn"
        variant="outline"
        class="border-foreground"
        :disabled="loading"
        @click="load"
      >
        <RefreshCw class="size-4" :class="{ 'animate-spin': loading }" />
        Atualizar
      </Button>
    </div>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-8 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Entra para ver o teu histórico</p>
      <p class="mt-2 text-sm text-muted-foreground">
        Só os jogadores com conta guardam partidas e lances.
      </p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <p v-else-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

    <div
      v-else-if="error"
      role="alert"
      class="mt-8 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700"
    >
      <span>{{ error }}</span>
      <Button size="sm" variant="outline" class="border-red-300" @click="load">
        Tentar novamente
      </Button>
    </div>

    <div
      v-else-if="games.length === 0"
      class="mt-8 rounded-xl border border-dashed bg-card px-5 py-10 text-center"
    >
      <p class="font-semibold">Ainda não há partidas terminadas.</p>
      <p class="mt-1 text-sm text-muted-foreground">
        Joga uma partida casual ou ranked para começares o teu histórico.
      </p>
      <Button as-child class="mt-5">
        <RouterLink to="/play">Jogar agora</RouterLink>
      </Button>
    </div>

    <template v-else>
      <section class="mt-6 grid gap-3 sm:grid-cols-4">
        <article class="rounded-xl border bg-card p-4">
          <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Total</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ counts.all }}</p>
        </article>
        <article class="rounded-xl border bg-card p-4">
          <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Vitórias</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-green-700">{{ counts.win }}</p>
        </article>
        <article class="rounded-xl border bg-card p-4">
          <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Empates</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-amber-700">{{ counts.draw }}</p>
        </article>
        <article class="rounded-xl border bg-card p-4">
          <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Derrotas</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-red-700">{{ counts.loss }}</p>
        </article>
      </section>

      <div class="mt-6 flex flex-wrap gap-2">
        <button
          v-for="entry in filters"
          :key="entry.id"
          type="button"
          class="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3.5 text-sm font-semibold transition-colors"
          :class="
            filter === entry.id
              ? 'border-primary bg-primary text-primary-foreground'
              : 'border-border bg-card hover:border-primary/50'
          "
          @click="filter = entry.id"
        >
          {{ entry.label }}
          <span
            class="rounded-full px-1.5 py-0.5 text-[11px] tabular-nums"
            :class="
              filter === entry.id
                ? 'bg-primary-foreground/20'
                : 'bg-muted text-muted-foreground'
            "
          >
            {{ counts[entry.id] }}
          </span>
        </button>
      </div>

      <div
        v-if="filteredGames.length === 0"
        class="mt-4 rounded-xl border border-dashed bg-card px-5 py-8 text-center text-sm text-muted-foreground"
      >
        Não há partidas com este resultado.
      </div>

      <ul v-else class="mt-4 space-y-3">
        <li
          v-for="game in filteredGames"
          :key="game.id"
          class="group rounded-xl border bg-card p-4 transition-shadow hover:shadow-sm"
        >
          <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex min-w-0 items-center gap-3">
              <span
                class="grid size-11 shrink-0 place-items-center rounded-xl"
                :class="outcome(game).iconBox"
                :title="outcome(game).label"
              >
                <component :is="outcome(game).icon" class="size-5" />
              </span>

              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <p class="truncate font-bold">
                    vs {{ opponent(game)?.name ?? 'Oponente' }}
                  </p>
                  <span
                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                    :class="game.is_rated ? 'bg-secondary text-primary' : 'bg-muted text-muted-foreground'"
                  >
                    {{ game.is_rated ? 'Ranked' : 'Casual' }}
                  </span>
                  <span
                    v-if="game.tournament_id"
                    class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                  >
                    Torneio
                  </span>
                </div>

                <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                  <span class="inline-flex items-center gap-1">
                    <Clock class="size-3.5" />
                    {{ timeControlLabel(game.time_control) }}
                  </span>
                  <span>{{ game.moves_count ?? 0 }} lances</span>
                  <span class="inline-flex items-center gap-1">
                    <CalendarDays class="size-3.5" />
                    {{ formatDate(game.finished_at ?? game.created_at) }}
                  </span>
                  <span v-if="reasonLabel(game.result_reason)" class="italic">
                    {{ reasonLabel(game.result_reason) }}
                  </span>
                </p>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
              <span
                v-if="ratingDelta(game) !== null"
                class="rounded-full px-2.5 py-1 text-xs font-bold tabular-nums"
                :class="ratingTone(ratingDelta(game))"
                title="Variação do rating nesta partida"
              >
                {{ formatRatingDelta(ratingDelta(game)) }} rating
              </span>

              <span
                class="rounded-full px-2.5 py-1 text-xs font-bold"
                :class="outcome(game).badge"
              >
                {{ outcome(game).label }}
              </span>

              <Button v-if="game.history_available === true" as-child variant="outline" size="sm" class="border-foreground">
                <RouterLink :to="`/history/${game.id}`">
                  Rever
                  <ChevronRight class="size-4" />
                </RouterLink>
              </Button>
              <span v-else class="text-xs text-muted-foreground">
                Sem histórico completo
              </span>
            </div>
          </div>
        </li>
       </ul>
    </template>

    <nav
      v-if="authStore.isLoggedIn && !loading && !error && lastPage > 1"
      aria-label="Páginas do histórico"
      class="mt-6 flex items-center justify-between gap-3"
    >
      <Button
        variant="outline"
        :disabled="page <= 1"
        @click="goToPage(page - 1)"
      >
        Anterior
      </Button>

      <span class="text-sm text-muted-foreground">
        Página {{ page }} de {{ lastPage }}
      </span>

      <Button
        variant="outline"
        :disabled="page >= lastPage"
        @click="goToPage(page + 1)"
      >
        Seguinte
      </Button>
    </nav>
  </div>
</template>
