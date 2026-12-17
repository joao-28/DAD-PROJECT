<script setup>
import { computed, inject, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { RouterLink } from 'vue-router'
import { Radio, TrendingUp, Trophy } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import { useSocketStore } from '@/stores/socket'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const socketStore = useSocketStore()
const authStore = useAuthStore()
const modeLabels = { ranked: 'ranked', tournament: 'torneio' }
const mineFirst = (rows) => [
  ...rows.filter((row) => row.bold),
  ...rows.filter((row) => !row.bold),
]
const isMe = (player) => {
  const me = authStore.currentUser
  return Boolean(me) && Boolean(player) && !player.guest && String(player.id) === String(me.id)
}

const initials = computed(() =>
  String(authStore.currentUser?.name ?? '?')
    .split(/[\s_.-]+/)
    .filter(Boolean)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase() || '?',
)

const ratingFormats = computed(() => [
  { id: 'blitz', label: 'Blitz', rating: authStore.currentUser?.ratings?.blitz?.rating ?? '—' },
  { id: 'rapid', label: 'Rapid', rating: authStore.currentUser?.ratings?.rapid?.rating ?? '—' },
  { id: 'classical', label: 'Classical', rating: authStore.currentUser?.ratings?.classical?.rating ?? '—' },
])

const liveGames = computed(() => {
  const rows = socketStore.lobby
    .filter((game) => game.status === 'playing')
    .map((game) => ({
      label: `${game.players.white?.name} vs ${game.players.black?.name}`,
      value: modeLabels[game.mode] ?? 'casual',
      bold: isMe(game.players.white) || isMe(game.players.black),
    }))

  return mineFirst(rows).slice(0, 3)
})
const openTournaments = ref([])
const tournaments = computed(() => {
  const rows = openTournaments.value.map((t) => ({
    label: `${t.name} · ${t.max_players} jogadores`,
    value: t.entry_fee > 0 ? `Entrada ${t.entry_fee} Ð` : 'Grátis',
    bold: t.is_registered === true,
  }))

  return mineFirst(rows).slice(0, 3)
})
const loadTournaments = async () => {
  try {
    const response = await axios.get(`${apiBaseURL}/tournaments`, {
      params: { status: 'registration' },
    })
    openTournaments.value = response.data.data
  } catch {
    // The card stays empty if the API is down
  }
}
const topEntries = ref([])
const myPosition = ref(null)

const ranking = computed(() => {
  const me = authStore.currentUser

  const rows = topEntries.value.map((entry) => ({
    label: `${entry.position}. ${entry.user.name}`,
    value: String(entry.rating),
    bold: me?.id === entry.user.id,
  }))

  if (me && myPosition.value && myPosition.value.position > 3) {
    rows.push({
      label: `${myPosition.value.position}. ${me.name}`,
      value: String(myPosition.value.rating),
      bold: true,
    })
  }
  return rows
})

watch(
  () => authStore.currentUser,
  async (me) => {
    loadTournaments()
    myPosition.value = null
    if (!me) return

    try {
      const { data } = await axios.get(`${apiBaseURL}/ladder/me`)
      myPosition.value = data
    } catch {
      // No personal row if the request fails
    }
  },
  { immediate: true },
)

onMounted(async () => {
  socketStore.refreshLobby()
  try {
    const ladderResponse = await axios.get(`${apiBaseURL}/ladder`)
    topEntries.value = ladderResponse.data.data.slice(0, 3)
  } catch {
    // The cards simply stay empty if the API is down
  }
})
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-10">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">
          {{ authStore.isLoggedIn ? `Olá, ${authStore.currentUser?.name}` : 'Damas Online' }}
        </h1>
        <p class="mt-1 text-sm text-muted-foreground">
          Joga uma partida, treina ou acompanha o que está a decorrer na plataforma.
        </p>
      </div>

      <div class="flex flex-wrap gap-2">
        <Button as-child size="sm">
          <RouterLink to="/play">Jogo rápido</RouterLink>
        </Button>
        <Button as-child size="sm" variant="outline" class="border-foreground">
          <RouterLink to="/training">Treino</RouterLink>
        </Button>
        <Button as-child size="sm" variant="outline" class="border-foreground">
          <RouterLink to="/game">Ranked</RouterLink>
        </Button>
      </div>
    </header>

    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
      <section class="rounded-xl border bg-card p-4 sm:p-5">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="text-sm font-bold">Tabuleiro</h2>
          <span class="text-xs text-muted-foreground">Treino livre</span>
        </div>
        <Board status-box />
        <p class="mt-3 text-xs text-muted-foreground">
          Arrasta as peças para experimentar o tabuleiro ou escolhe um modo acima para jogar a sério.
        </p>
      </section>

      <aside class="flex flex-col gap-6">
        <section class="overflow-hidden rounded-xl border bg-card">
          <div class="border-b px-4 py-3">
            <h2 class="text-sm font-bold">Conta</h2>
          </div>

          <div v-if="authStore.isLoggedIn" class="px-4 py-4">
            <div class="flex items-center gap-3">
              <span class="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-sm font-bold text-primary">
                {{ initials }}
              </span>
              <div class="min-w-0">
                <p class="truncate text-sm font-semibold">{{ authStore.currentUser?.name }}</p>
                <p class="truncate text-xs text-muted-foreground">{{ authStore.currentUser?.email }}</p>
              </div>
            </div>

            <dl class="mt-4 grid grid-cols-3 gap-2">
              <div
                v-for="format in ratingFormats"
                :key="format.id"
                class="rounded-lg border bg-background/60 px-2 py-2 text-center"
              >
                <dt class="text-[11px] font-medium text-muted-foreground">{{ format.label }}</dt>
                <dd class="mt-0.5 text-base font-extrabold tabular-nums">{{ format.rating }}</dd>
              </div>
            </dl>

            <div class="mt-4 flex flex-wrap gap-2">
              <Button as-child size="sm" variant="outline" class="border-foreground">
                <RouterLink to="/statistics">Estatísticas</RouterLink>
              </Button>
              <Button as-child size="sm" variant="outline" class="border-foreground">
                <RouterLink to="/history">Histórico</RouterLink>
              </Button>
            </div>
          </div>

          <div v-else class="px-4 py-4">
            <p class="text-sm text-muted-foreground">
              Entra ou cria conta para guardares o teu rating, histórico e carteira.
            </p>
            <div class="mt-3 flex flex-wrap gap-2">
              <Button as-child size="sm">
                <RouterLink to="/login">Entrar</RouterLink>
              </Button>
              <Button as-child size="sm" variant="outline" class="border-foreground">
                <RouterLink to="/register">Registar</RouterLink>
              </Button>
            </div>
          </div>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
          <div class="border-b px-4 py-3">
            <h2 class="text-sm font-bold">Atalhos</h2>
          </div>
          <nav class="divide-y text-sm">
            <RouterLink to="/ranking" class="flex items-center justify-between px-4 py-2.5 transition-colors hover:bg-accent/50">
              <span class="font-medium">Ranking</span>
              <span class="text-xs text-muted-foreground">Blitz, Rapid e Classical</span>
            </RouterLink>
            <RouterLink to="/tournaments" class="flex items-center justify-between px-4 py-2.5 transition-colors hover:bg-accent/50">
              <span class="font-medium">Torneios</span>
              <span class="text-xs text-muted-foreground">Ver e inscrever</span>
            </RouterLink>
            <RouterLink to="/shop" class="flex items-center justify-between px-4 py-2.5 transition-colors hover:bg-accent/50">
              <span class="font-medium">Loja</span>
              <span class="text-xs text-muted-foreground">Temas e peças</span>
            </RouterLink>
          </nav>
        </section>
      </aside>
    </div>

    <div class="mt-6 grid gap-5 md:grid-cols-3">
      <section class="overflow-hidden rounded-xl border bg-card">
        <div class="flex items-center justify-between border-b px-4 py-3">
          <h2 class="flex items-center gap-2 text-sm font-bold">
            <Radio class="size-4 text-primary" />
            Em direto
          </h2>
          <RouterLink to="/watch" class="text-xs font-semibold text-primary hover:underline">
            Assistir
          </RouterLink>
        </div>
        <p v-if="liveGames.length === 0" class="px-4 py-4 text-sm text-muted-foreground">
          Sem partidas a decorrer.
        </p>
        <ul v-else class="divide-y">
          <li
            v-for="row in liveGames"
            :key="row.label"
            class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
          >
            <span class="truncate" :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
            <span class="shrink-0 text-xs text-muted-foreground">{{ row.value }}</span>
          </li>
        </ul>
      </section>

      <section class="overflow-hidden rounded-xl border bg-card">
        <div class="flex items-center justify-between border-b px-4 py-3">
          <h2 class="flex items-center gap-2 text-sm font-bold">
            <Trophy class="size-4 text-primary" />
            Torneios abertos
          </h2>
          <RouterLink to="/tournaments" class="text-xs font-semibold text-primary hover:underline">
            Ver todos
          </RouterLink>
        </div>
        <p v-if="tournaments.length === 0" class="px-4 py-4 text-sm text-muted-foreground">
          Sem torneios abertos.
        </p>
        <ul v-else class="divide-y">
          <li
            v-for="row in tournaments"
            :key="row.label"
            class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
          >
            <span class="truncate" :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
            <span class="shrink-0 text-xs text-muted-foreground">{{ row.value }}</span>
          </li>
        </ul>
      </section>

      <section class="overflow-hidden rounded-xl border bg-card">
        <div class="flex items-center justify-between border-b px-4 py-3">
          <h2 class="flex items-center gap-2 text-sm font-bold">
            <TrendingUp class="size-4 text-primary" />
            Ranking
          </h2>
          <RouterLink to="/ranking" class="text-xs font-semibold text-primary hover:underline">
            Ver ranking
          </RouterLink>
        </div>
        <p v-if="ranking.length === 0" class="px-4 py-4 text-sm text-muted-foreground">
          Ainda sem jogadores.
        </p>
        <ul v-else class="divide-y">
          <li
            v-for="row in ranking"
            :key="row.label"
            class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
          >
            <span class="truncate" :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
            <span
              class="shrink-0 tabular-nums"
              :class="row.bold ? 'font-bold' : 'text-muted-foreground'"
            >
              {{ row.value }}
            </span>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>
