<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { Medal, RefreshCw, Trophy } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const modes = [
  { id: 'blitz', label: 'Blitz', hint: 'Partidas muito rápidas' },
  { id: 'rapid', label: 'Rapid', hint: 'Partidas rápidas' },
  { id: 'classical', label: 'Classical', hint: 'Partidas clássicas' },
]

const mode = ref('rapid')
const rankingByFormat = ref({ blitz: [], rapid: [], classical: [] })
const loading = ref(true)
const error = ref(null)

const currentMode = computed(
  () => modes.find((entry) => entry.id === mode.value) ?? modes[0],
)

const players = computed(() => (rankingByFormat.value[mode.value] ?? []).slice(0, 10))

const podium = computed(() => {
  const list = players.value
  const order = [list[1], list[0], list[2]]

  return order.filter(Boolean).map((player) => ({
    ...player,
    rank: list.indexOf(player) + 1,
  }))
})

const rest = computed(() =>
  players.value.slice(3).map((player, index) => ({
    ...player,
    rank: index + 4,
  })),
)

const myName = computed(() => authStore.currentUser?.name ?? '')
const myIndex = computed(() =>
  players.value.findIndex((player) => player.name === myName.value),
)
const me = computed(() => (myIndex.value >= 0 ? players.value[myIndex.value] : null))

const loadRankings = async () => {
  loading.value = true
  error.value = null

  try {
    const entries = await Promise.all(
      modes.map(async (format) => {
        const response = await fetch(`${apiBaseURL}/ladder?format=${format.id}`, {
          headers: { Accept: 'application/json' },
        })

        if (!response.ok) throw new Error(`ladder-${format.id}`)

        const payload = await response.json()
        const rows = (payload.data ?? []).map((row, index) => ({
          name: row.user?.name ?? row.name ?? 'Jogador',
          photo: row.user?.photo_url ?? null,
          rating: Number(row.rating) || 0,
          games: Number(row.games_played) || 0,
          ratedGames: Number(row.rated_games) || 0,
          provisional: Boolean(row.is_provisional),
          position: Number(row.position) || index + 1,
        }))

        return [format.id, rows]
      }),
    )

    rankingByFormat.value = Object.fromEntries(entries)
  } catch {
    error.value = 'Não foi possível carregar o ranking.'
  } finally {
    loading.value = false
  }
}

const tierFor = (rating) => {
  if (rating >= 1800) return 'Diamante'
  if (rating >= 1600) return 'Platina'
  if (rating >= 1400) return 'Ouro'
  if (rating >= 1200) return 'Prata'

  return 'Bronze'
}

const tierClass = (rating) => {
  if (rating >= 1800) return 'bg-[#E7E3FF] text-[#4B3F9E]'
  if (rating >= 1600) return 'bg-[#DFF2F2] text-[#2F6F6F]'
  if (rating >= 1400) return 'bg-[#FBEFC4] text-[#8A6A00]'
  if (rating >= 1200) return 'bg-[#E8ECEF] text-[#5B6770]'

  return 'bg-[#F3E1D3] text-[#8A4B23]'
}

const podiumAccent = (rank) => {
  if (rank === 1) return 'border-t-4 border-t-[#D9A400]'
  if (rank === 2) return 'border-t-4 border-t-[#9AA6AE]'

  return 'border-t-4 border-t-[#C9824B]'
}

const initials = (name) =>
  String(name ?? '?')
    .split(/[\s_.-]+/)
    .filter(Boolean)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase() || '?'

onMounted(loadRankings)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-3xl font-extrabold">
          <Trophy class="size-7 text-primary" />
          Ranking
        </h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Cada formato tem o seu próprio Elo: Blitz, Rapid e Classical.
        </p>
      </div>

      <Button
        variant="outline"
        class="border-foreground"
        :disabled="loading"
        @click="loadRankings"
      >
        <RefreshCw class="size-4" :class="{ 'animate-spin': loading }" />
        Atualizar
      </Button>
    </div>

    <div class="mt-6 grid gap-2 sm:grid-cols-3">
      <button
        v-for="format in modes"
        :key="format.id"
        type="button"
        class="flex flex-col rounded-xl border px-4 py-3 text-left transition-colors"
        :class="
          mode === format.id
            ? 'border-primary bg-primary text-primary-foreground shadow-sm'
            : 'border-border bg-card hover:border-primary/50'
        "
        @click="mode = format.id"
      >
        <span class="text-sm font-bold">{{ format.label }}</span>
        <span
          class="mt-0.5 text-xs"
          :class="mode === format.id ? 'text-primary-foreground/80' : 'text-muted-foreground'"
        >
          {{ format.hint }}
        </span>
      </button>
    </div>

    <p v-if="loading" class="mt-8 rounded-xl border bg-card px-5 py-10 text-center text-sm text-muted-foreground">
      A carregar o ranking de {{ currentMode.label }}…
    </p>

    <div
      v-else-if="error"
      role="alert"
      class="mt-8 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700"
    >
      <span>{{ error }}</span>
      <Button size="sm" variant="outline" class="border-red-300" @click="loadRankings">
        Tentar novamente
      </Button>
    </div>

    <div
      v-else-if="players.length === 0"
      class="mt-8 rounded-xl border border-dashed bg-card px-5 py-10 text-center"
    >
      <p class="font-semibold">Ainda não há jogadores classificados em {{ currentMode.label }}.</p>
      <p class="mt-1 text-sm text-muted-foreground">
        Joga uma partida ranked neste formato para entrares no ranking.
      </p>
    </div>

    <template v-else>
      <section v-if="podium.length > 0" class="mt-8">
        <h2 class="text-base font-bold">Pódio · {{ currentMode.label }}</h2>
        <div class="mt-4 grid items-end gap-4 sm:grid-cols-3">
          <article
            v-for="player in podium"
            :key="`${mode}-${player.name}`"
            class="relative flex flex-col items-center rounded-xl border bg-card px-4 pb-5 pt-6 text-center shadow-sm"
            :class="[
              podiumAccent(player.rank),
              player.rank === 1 ? 'sm:order-2 sm:pb-7 sm:pt-8' : '',
              player.rank === 2 ? 'sm:order-1' : '',
              player.rank === 3 ? 'sm:order-3' : '',
              player.name === myName ? 'ring-2 ring-primary ring-offset-2 ring-offset-background' : '',
            ]"
          >
            <span
              class="flex size-9 items-center justify-center rounded-full text-sm font-extrabold"
              :class="
                player.rank === 1
                  ? 'bg-[#FBEFC4] text-[#8A6A00]'
                  : player.rank === 2
                    ? 'bg-[#E8ECEF] text-[#5B6770]'
                    : 'bg-[#F3E1D3] text-[#8A4B23]'
              "
            >
              <Medal class="size-4" />
              {{ player.rank }}.º
            </span>

            <div class="mt-3 grid size-14 place-items-center overflow-hidden rounded-full bg-secondary text-lg font-extrabold text-primary">
              <img
                v-if="player.photo"
                :src="player.photo"
                :alt="`Foto de ${player.name}`"
                class="size-full object-cover"
              />
              <template v-else>{{ initials(player.name) }}</template>
            </div>

            <p class="mt-2 max-w-full truncate font-bold">
              {{ player.name }}
              <span
                v-if="player.provisional"
                class="ml-0.5 font-bold text-primary"
                title="Rating provisório"
              >
                *
              </span>
            </p>

            <span
              class="mt-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
              :class="tierClass(player.rating)"
            >
              {{ tierFor(player.rating) }}
            </span>

            <p class="mt-3 text-3xl font-extrabold tabular-nums">{{ player.rating }}</p>
            <p class="text-xs text-muted-foreground">Elo</p>

            <p class="mt-2 text-xs text-muted-foreground tabular-nums">
              {{ player.games }} {{ player.games === 1 ? 'jogo' : 'jogos' }}
            </p>
          </article>
        </div>
      </section>

      <section v-if="rest.length > 0" class="mt-6 overflow-hidden rounded-xl border bg-card">
        <div class="flex items-center justify-between border-b px-4 py-3">
          <h2 class="text-base font-bold">Restantes lugares · {{ currentMode.label }}</h2>
          <span class="text-xs text-muted-foreground">Top 10</span>
        </div>

        <ul class="divide-y">
          <li
            v-for="player in rest"
            :key="`${mode}-${player.name}`"
            class="grid grid-cols-[2.5rem_1fr_auto] items-center gap-3 px-4 py-3 sm:grid-cols-[3rem_1fr_7rem_6rem_5rem]"
            :class="player.name === myName ? 'bg-secondary/60' : ''"
          >
            <span class="text-sm font-bold tabular-nums text-muted-foreground">
              {{ player.rank }}.º
            </span>

            <span class="min-w-0">
              <span class="flex items-center gap-2">
                <span class="hidden size-8 shrink-0 place-items-center overflow-hidden rounded-full bg-secondary text-xs font-bold text-primary sm:grid">
                  <img
                    v-if="player.photo"
                    :src="player.photo"
                    :alt="`Foto de ${player.name}`"
                    class="size-full object-cover"
                  />
                  <template v-else>{{ initials(player.name) }}</template>
                </span>
                <span class="truncate text-sm font-semibold">
                  {{ player.name }}
                  <span
                    v-if="player.provisional"
                    class="ml-0.5 font-bold text-primary"
                    title="Rating provisório"
                  >
                    *
                  </span>
                  <span v-if="player.name === myName" class="ml-2 text-[11px] font-bold text-primary">
                    Tu
                  </span>
                </span>
              </span>
              <span class="mt-1 flex items-center gap-2 sm:hidden">
                <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="tierClass(player.rating)">
                  {{ tierFor(player.rating) }}
                </span>
                <span class="text-xs text-muted-foreground tabular-nums">{{ player.games }} jogos</span>
              </span>
            </span>

            <span class="hidden text-center sm:block">
              <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="tierClass(player.rating)">
                {{ tierFor(player.rating) }}
              </span>
            </span>

            <span class="text-right text-sm font-extrabold tabular-nums">{{ player.rating }}</span>

            <span class="hidden text-right text-sm tabular-nums text-muted-foreground sm:block">
              {{ player.games }}
            </span>
          </li>
        </ul>
      </section>

      <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs text-muted-foreground">
        <p>
          <span class="font-bold text-foreground">*</span>
          Rating provisório: menos de 10 jogos classificados ou Elo abaixo de 1200.
        </p>
        <p v-if="me" class="font-semibold text-foreground">
          A tua posição · {{ myIndex + 1 }}.º · {{ currentMode.label }} {{ me.rating }}
        </p>
      </div>
    </template>
  </div>
</template>
