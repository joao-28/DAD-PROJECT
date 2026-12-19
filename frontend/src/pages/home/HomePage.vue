<script setup>
import { computed, inject, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { RouterLink } from 'vue-router'
import { ChevronRight, Radio, TrendingUp, Trophy } from '@lucide/vue'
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
    id: t.id,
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
    rank: entry.position,
    name: entry.user.name,
    photo: entry.user.photo_url ?? null,
    value: String(entry.rating),
    bold: me?.id === entry.user.id,
  }))

  if (me && myPosition.value && myPosition.value.position > 3) {
    rows.push({
      rank: myPosition.value.position,
      name: me.name,
      photo: me.photo_url ?? null,
      value: String(myPosition.value.rating),
      bold: true,
    })
  }
  return rows
})

const initials = (name) =>
  String(name ?? '?')
    .split(/[\s_.-]+/)
    .filter(Boolean)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase() || '?'

const rankCardClass = (rank) => {
  if (rank === 1) return 'border-[#E7D28A] bg-[#FBF4D8] dark:border-amber-400/30 dark:bg-amber-400/10'
  if (rank === 2) return 'border-[#D5DDE2] bg-[#F1F4F6] dark:border-slate-300/20 dark:bg-slate-300/10'
  if (rank === 3) return 'border-[#E3C3A2] bg-[#F8E9DB] dark:border-orange-400/25 dark:bg-orange-400/10'

  return 'border-border bg-background/50'
}

const rankBadgeClass = (rank) => {
  if (rank === 1) return 'bg-[#E9C96A] text-[#5A4300]'
  if (rank === 2) return 'bg-[#D6DDE2] text-[#45525C]'
  if (rank === 3) return 'bg-[#E3B58A] text-[#6B3B16]'

  return 'bg-secondary text-primary'
}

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
      <div class="flex-[0_1_440px]">
        <Board status-box />
      </div>
    </section>

    <section class="grid gap-5 grid-cols-[repeat(auto-fit,minmax(300px,1fr))]">
      <section class="flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-sm">
        <div class="flex items-center justify-between gap-2 border-b px-4 py-3">
          <h2 class="flex items-center gap-2 text-sm font-bold">
            <span class="grid size-8 place-items-center rounded-lg bg-secondary text-primary">
              <Radio class="size-4" />
            </span>
            Em direto
          </h2>
          <Button as-child size="xs" variant="outline" class="border-foreground/25 px-2.5">
            <RouterLink to="/watch">Assistir</RouterLink>
          </Button>
        </div>
        <p v-if="liveGames.length === 0" class="flex flex-1 items-center px-4 py-5 text-sm text-muted-foreground">
          Sem partidas a decorrer.
        </p>
        <ul v-else class="flex-1 space-y-2 p-3">
          <li
            v-for="row in liveGames"
            :key="row.label"
            class="flex items-center justify-between gap-3 rounded-lg border bg-background/50 px-3 py-2.5 text-sm transition-colors hover:border-primary/40"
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
          <Button as-child size="xs" variant="outline" class="border-foreground/25 px-2.5">
            <RouterLink to="/tournaments">Ver todos</RouterLink>
          </Button>
        </div>
        <p v-if="tournaments.length === 0" class="flex flex-1 items-center px-4 py-5 text-sm text-muted-foreground">
          Sem torneios abertos.
        </p>
        <ul v-else class="flex-1 space-y-2 p-3">
          <li v-for="row in tournaments" :key="row.id">
            <RouterLink
              :to="`/tournaments/${row.id}`"
              class="flex items-center justify-between gap-3 rounded-lg border bg-background/50 px-3 py-2.5 text-sm transition-colors hover:border-primary/50 hover:bg-secondary/50"
            >
              <span class="truncate" :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
              <span class="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
                {{ row.value }}
                <ChevronRight class="size-3.5" />
              </span>
            </RouterLink>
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
          <Button as-child size="xs" variant="outline" class="border-foreground/25 px-2.5">
            <RouterLink to="/ranking">Ver ranking</RouterLink>
          </Button>
        </div>
        <p v-if="ranking.length === 0" class="flex flex-1 items-center px-4 py-5 text-sm text-muted-foreground">
          Ainda sem jogadores.
        </p>
        <ul v-else class="flex-1 space-y-2 p-3">
          <li
            v-for="row in ranking"
            :key="row.rank"
            class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm transition-colors"
            :class="[rankCardClass(row.rank), row.bold ? 'ring-1 ring-primary/40' : '']"
          >
            <span class="flex min-w-0 items-center gap-2.5">
              <span
                class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-extrabold tabular-nums"
                :class="rankBadgeClass(row.rank)"
              >
                {{ row.rank }}
              </span>
              <span class="grid size-8 shrink-0 place-items-center overflow-hidden rounded-full bg-secondary text-[11px] font-bold text-primary">
                <img
                  v-if="row.photo"
                  :src="row.photo"
                  :alt="`Foto de ${row.name}`"
                  class="size-full object-cover"
                />
                <template v-else>{{ initials(row.name) }}</template>
              </span>
              <span class="min-w-0">
                <span class="block truncate font-semibold">{{ row.name }}</span>
                <span v-if="row.bold" class="text-[10px] font-bold uppercase tracking-wide text-primary">
                  Tu
                </span>
              </span>
            </span>
            <span class="shrink-0 rounded-md bg-card/80 px-2 py-0.5 text-sm font-extrabold tabular-nums">
              {{ row.value }}
            </span>
          </li>
        </ul>
      </section>
    </section>
  </div>
</template>