<script setup>
import { computed, inject, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import InfoCard from '@/components/home/InfoCard.vue'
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
  <div class="mx-auto flex max-w-[1200px] flex-col gap-10 p-5 sm:p-10">
    <section class="flex flex-wrap items-center gap-12">
      <div class="flex flex-[1_1_380px] flex-col items-start gap-4">
        <span class="inline-flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-xs font-semibold text-muted-foreground">
          <span class="size-1.5 rounded-full bg-primary" />
          Damas portuguesas
        </span>
        <h1 class="text-3xl font-bold leading-tight tracking-tight sm:text-4xl">
          Joga, treina ou assiste a partidas em direto.
        </h1>
        <p class="max-w-[460px] text-base text-muted-foreground">
          Partidas casuais e ranked contra outros jogadores, treino contra o bot
          e transmissão de torneios em direto.
        </p>
        <div class="mt-1 flex flex-wrap gap-3">
          <Button as-child size="lg">
            <RouterLink to="/play">Jogo rápido</RouterLink>
          </Button>
          <Button as-child size="lg" variant="outline" class="border-foreground">
            <RouterLink to="/training">Treino</RouterLink>
          </Button>
          <Button as-child size="lg" variant="outline" class="border-foreground">
            <RouterLink to="/game">Ranked</RouterLink>
          </Button>
        </div>
      </div>
      <div class="flex-[0_1_440px]">
        <Board status-box />
      </div>
    </section>

    <section class="grid gap-5 grid-cols-[repeat(auto-fit,minmax(300px,1fr))]">
      <InfoCard title="Em direto" :rows="liveGames" empty="Sem partidas a decorrer." />
      <InfoCard title="Torneios abertos" :rows="tournaments" empty="Sem torneios abertos." />
      <InfoCard title="Ranking" :rows="ranking" empty="Ainda sem jogadores." />
    </section>
  </div>
</template>