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
  <div class="mx-auto max-w-[1200px] p-5 sm:p-10">
    <section class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_440px] lg:items-stretch">
      <div class="flex min-w-0 flex-col gap-6">
        <div class="flex flex-col gap-5">
          <h1 class="text-4xl font-extrabold leading-[1.05] sm:text-[52px]">
            Damas portuguesas, ao vivo.
          </h1>
          <p class="max-w-[460px] text-lg text-muted-foreground">
            Joga contra outros jogadores, treina com o bot ou assiste a partidas
            ranked e torneios em direto.
          </p>
          <div class="flex flex-wrap gap-3">
            <Button as-child size="lg" class="h-12 px-7 text-base">
              <RouterLink to="/play">Jogo rápido</RouterLink>
            </Button>
            <Button as-child size="lg" variant="outline" class="h-12 border-foreground px-7 text-base">
              <RouterLink to="/training">Treino</RouterLink>
            </Button>
            <Button as-child size="lg" variant="outline" class="h-12 border-foreground px-7 text-base">
              <RouterLink to="/game">Ranked</RouterLink>
            </Button>
          </div>
        </div>

        <div class="grid flex-1 gap-4 sm:grid-cols-3">
          <section class="flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-sm">
            <div class="flex items-center justify-between gap-2 border-b px-4 py-3">
              <h2 class="flex items-center gap-2 text-sm font-bold">
                <span class="grid size-8 place-items-center rounded-lg bg-secondary text-primary">
                  <Radio class="size-4" />
                </span>
                Em direto
              </h2>
              <RouterLink to="/watch" class="text-xs font-semibold text-primary hover:underline">
                Assistir
              </RouterLink>
            </div>
            <p v-if="liveGames.length === 0" class="flex flex-1 items-center px-4 py-4 text-sm text-muted-foreground">
              Sem partidas a decorrer.
            </p>
            <ul v-else class="flex-1 divide-y">
              <li
                v-for="row in liveGames"
                :key="row.label"
                class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
              >
                <span class="truncate" :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
                <span class="shrink-0 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-secondary-foreground">
                  {{ row.value }}
                </span>
              </li>
            </ul>
          </section>

          <section class="flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-sm">
            <div class="flex items-center justify-between gap-2 border-b px-4 py-3">
              <h2 class="flex items-center gap-2 text-sm font-bold">
                <span class="grid size-8 place-items-center rounded-lg bg-secondary text-primary">
                  <Trophy class="size-4" />
                </span>
                Torneios abertos
              </h2>
              <RouterLink to="/tournaments" class="text-xs font-semibold text-primary hover:underline">
                Ver todos
              </RouterLink>
            </div>
            <p v-if="tournaments.length === 0" class="flex flex-1 items-center px-4 py-4 text-sm text-muted-foreground">
              Sem torneios abertos.
            </p>
            <ul v-else class="flex-1 divide-y">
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

          <section class="flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-sm">
            <div class="flex items-center justify-between gap-2 border-b px-4 py-3">
              <h2 class="flex items-center gap-2 text-sm font-bold">
                <span class="grid size-8 place-items-center rounded-lg bg-secondary text-primary">
                  <TrendingUp class="size-4" />
                </span>
                Ranking
              </h2>
              <RouterLink to="/ranking" class="text-xs font-semibold text-primary hover:underline">
                Ver ranking
              </RouterLink>
            </div>
            <p v-if="ranking.length === 0" class="flex flex-1 items-center px-4 py-4 text-sm text-muted-foreground">
              Ainda sem jogadores.
            </p>
            <ul v-else class="flex-1 divide-y">
              <li
                v-for="row in ranking"
                :key="row.label"
                class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
              >
                <span class="truncate tabular-nums" :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
                <span
                  class="shrink-0 font-semibold tabular-nums"
                  :class="row.bold ? 'text-primary' : 'text-muted-foreground'"
                >
                  {{ row.value }}
                </span>
              </li>
            </ul>
          </section>
        </div>
      </div>

      <div class="mx-auto w-full max-w-[440px] lg:mx-0">
        <Board status-box />
      </div>
    </section>
  </div>
</template>