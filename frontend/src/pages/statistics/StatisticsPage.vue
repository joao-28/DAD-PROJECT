<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { BarChart3, Percent, RefreshCw, Swords, Target, TrendingUp } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const stats = ref(null)
const loading = ref(false)
const error = ref(null)

const formats = [
  { id: 'blitz', label: 'Blitz', hint: 'Partidas muito rápidas' },
  { id: 'rapid', label: 'Rapid', hint: 'Partidas rápidas' },
  { id: 'classical', label: 'Classical', hint: 'Partidas clássicas' },
]

const summary = computed(
  () => stats.value?.summary ?? { games: 0, wins: 0, losses: 0, draws: 0, win_rate: 0 },
)

const formatRows = computed(() =>
  formats.map((format) => {
    const data = stats.value?.formats?.[format.id] ?? {
      games: 0,
      wins: 0,
      losses: 0,
      draws: 0,
    }
    const games = Number(data.games) || 0
    const wins = Number(data.wins) || 0
    const losses = Number(data.losses) || 0
    const draws = Number(data.draws) || 0
    const winRate = games > 0 ? Math.round((wins / games) * 1000) / 10 : 0

    return {
      ...format,
      rating: Number(stats.value?.ratings?.[format.id] ?? 1000),
      games,
      wins,
      losses,
      draws,
      winRate,
      winPercent: games > 0 ? (wins / games) * 100 : 0,
      lossPercent: games > 0 ? (losses / games) * 100 : 0,
      drawPercent: games > 0 ? (draws / games) * 100 : 0,
    }
  }),
)

const summaryRate = computed(() => Number(summary.value.win_rate) || 0)

const sumPercents = computed(() => {
  const total = Number(summary.value.games) || 0

  if (total === 0) return { win: 0, loss: 0, draw: 0 }

  return {
    win: (Number(summary.value.wins) / total) * 100,
    loss: (Number(summary.value.losses) / total) * 100,
    draw: (Number(summary.value.draws) / total) * 100,
  }
})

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

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/stats`)
    stats.value = response.data.data ?? response.data
  } catch {
    error.value = 'Não foi possível carregar as estatísticas.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-3xl font-extrabold">
          <BarChart3 class="size-7 text-primary" />
          Estatísticas
        </h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Resumo das tuas partidas terminadas, por formato.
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
      <p class="text-lg font-bold">Entra para ver as tuas estatísticas</p>
      <p class="mt-2 text-sm text-muted-foreground">
        Acompanha o teu desempenho e o teu rating em cada formato.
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

    <template v-else>
      <section class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <article class="rounded-xl border bg-card p-4">
          <div class="flex items-center justify-between">
            <p class="text-sm font-semibold text-muted-foreground">Partidas</p>
            <span class="grid size-9 place-items-center rounded-lg bg-secondary text-primary">
              <Swords class="size-4" />
            </span>
          </div>
          <p class="mt-3 text-3xl font-extrabold tabular-nums">{{ summary.games }}</p>
          <p class="mt-1 text-xs text-muted-foreground">Partidas terminadas</p>
        </article>

        <article class="rounded-xl border bg-card p-4">
          <div class="flex items-center justify-between">
            <p class="text-sm font-semibold text-muted-foreground">Vitórias</p>
            <span class="grid size-9 place-items-center rounded-lg bg-green-100 text-green-700">
              <TrendingUp class="size-4" />
            </span>
          </div>
          <p class="mt-3 text-3xl font-extrabold tabular-nums text-green-700">{{ summary.wins }}</p>
          <p class="mt-1 text-xs text-muted-foreground">Partidas ganhas</p>
        </article>

        <article class="rounded-xl border bg-card p-4">
          <div class="flex items-center justify-between">
            <p class="text-sm font-semibold text-muted-foreground">Derrotas</p>
            <span class="grid size-9 place-items-center rounded-lg bg-red-100 text-red-700">
              <Target class="size-4" />
            </span>
          </div>
          <p class="mt-3 text-3xl font-extrabold tabular-nums text-red-700">{{ summary.losses }}</p>
          <p class="mt-1 text-xs text-muted-foreground">Partidas perdidas</p>
        </article>

        <article class="rounded-xl border bg-card p-4">
          <div class="flex items-center justify-between">
            <p class="text-sm font-semibold text-muted-foreground">Empates</p>
            <span class="grid size-9 place-items-center rounded-lg bg-amber-100 text-amber-700">
              <Percent class="size-4" />
            </span>
          </div>
          <p class="mt-3 text-3xl font-extrabold tabular-nums">{{ summary.draws }}</p>
          <p class="mt-1 text-xs text-muted-foreground">Partidas empatadas</p>
        </article>
      </section>

      <section class="mt-4 rounded-xl border bg-card p-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h2 class="text-base font-bold">Taxa de vitórias</h2>
            <p class="text-sm text-muted-foreground">Percentagem de partidas ganhas.</p>
          </div>
          <p class="text-3xl font-extrabold tabular-nums text-primary">{{ summaryRate }}%</p>
        </div>

        <div class="mt-4 flex h-3 w-full overflow-hidden rounded-full bg-muted">
          <span class="bg-green-600" :style="{ width: `${sumPercents.win}%` }" />
          <span class="bg-amber-400" :style="{ width: `${sumPercents.draw}%` }" />
          <span class="bg-red-500" :style="{ width: `${sumPercents.loss}%` }" />
        </div>

        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
          <span class="inline-flex items-center gap-1.5">
            <span class="size-2 rounded-full bg-green-600" />
            Vitórias {{ summary.wins }}
          </span>
          <span class="inline-flex items-center gap-1.5">
            <span class="size-2 rounded-full bg-amber-400" />
            Empates {{ summary.draws }}
          </span>
          <span class="inline-flex items-center gap-1.5">
            <span class="size-2 rounded-full bg-red-500" />
            Derrotas {{ summary.losses }}
          </span>
        </div>
      </section>

      <section class="mt-6">
        <div class="flex flex-wrap items-end justify-between gap-2">
          <div>
            <h2 class="text-lg font-bold">Por formato</h2>
            <p class="text-sm text-muted-foreground">Rating atual e resultados em cada ritmo de jogo.</p>
          </div>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-3">
          <article
            v-for="format in formatRows"
            :key="format.id"
            class="flex flex-col rounded-xl border bg-card p-5"
          >
            <div class="flex items-start justify-between gap-2">
              <div>
                <h3 class="font-bold">{{ format.label }}</h3>
                <p class="text-xs text-muted-foreground">{{ format.hint }}</p>
              </div>
              <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold" :class="tierClass(format.rating)">
                {{ tierFor(format.rating) }}
              </span>
            </div>

            <div class="mt-4 flex items-end justify-between gap-2">
              <div>
                <p class="text-xs text-muted-foreground">Rating</p>
                <p class="text-2xl font-extrabold tabular-nums">{{ format.rating }}</p>
              </div>
              <div class="text-right">
                <p class="text-xs text-muted-foreground">Win rate</p>
                <p class="text-lg font-bold tabular-nums">{{ format.winRate }}%</p>
              </div>
            </div>

            <div class="mt-3 flex h-2 w-full overflow-hidden rounded-full bg-muted">
              <span class="bg-green-600" :style="{ width: `${format.winPercent}%` }" />
              <span class="bg-amber-400" :style="{ width: `${format.drawPercent}%` }" />
              <span class="bg-red-500" :style="{ width: `${format.lossPercent}%` }" />
            </div>

            <div class="mt-4 grid grid-cols-4 gap-2 border-t pt-3 text-center">
              <div>
                <p class="text-xs text-muted-foreground">Jogos</p>
                <p class="font-bold tabular-nums">{{ format.games }}</p>
              </div>
              <div>
                <p class="text-xs text-muted-foreground">V</p>
                <p class="font-bold tabular-nums text-green-700">{{ format.wins }}</p>
              </div>
              <div>
                <p class="text-xs text-muted-foreground">D</p>
                <p class="font-bold tabular-nums text-red-700">{{ format.losses }}</p>
              </div>
              <div>
                <p class="text-xs text-muted-foreground">E</p>
                <p class="font-bold tabular-nums">{{ format.draws }}</p>
              </div>
            </div>
          </article>
        </div>

        <p class="mt-4 text-xs text-muted-foreground">
          V = vitórias, D = derrotas, E = empates. Apenas partidas terminadas.
        </p>
      </section>

      <div
        v-if="summary.games === 0"
        class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed bg-card px-5 py-6"
      >
        <div>
          <p class="font-semibold">Ainda não tens partidas terminadas.</p>
          <p class="mt-1 text-sm text-muted-foreground">
            Joga uma partida casual ou ranked para começares a construir o teu histórico.
          </p>
        </div>
        <Button as-child>
          <RouterLink to="/play">Jogar agora</RouterLink>
        </Button>
      </div>
    </template>
  </div>
</template>
