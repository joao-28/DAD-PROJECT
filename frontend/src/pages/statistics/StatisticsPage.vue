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
const historyFormat = ref('rapid')
const hoveredPoint = ref(null)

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

const historyEntries = computed(
  () => stats.value?.rating_history?.[historyFormat.value] ?? [],
)

const historyFormatMeta = computed(
  () => formats.find((format) => format.id === historyFormat.value) ?? formats[0],
)

const historySummary = computed(() => {
  const entries = historyEntries.value

  if (entries.length === 0) return null

  const start = Number(entries[0].rating_before) || 0
  const end = Number(entries[entries.length - 1].rating_after) || 0
  const ratings = [start, ...entries.map((entry) => Number(entry.rating_after) || 0)]

  return {
    current: end,
    change: end - start,
    best: Math.max(...ratings),
    worst: Math.min(...ratings),
    games: entries.length,
  }
})

const chartData = computed(() => {
  const entries = historyEntries.value

  if (entries.length === 0) return null

  const raw = [
    {
      rating: Number(entries[0].rating_before) || 0,
      date: entries[0].created_at,
      delta: null,
    },
    ...entries.map((entry) => ({
      rating: Number(entry.rating_after) || 0,
      date: entry.created_at,
      delta: Number(entry.rating_delta) || 0,
    })),
  ]

  const values = raw.map((point) => point.rating)
  const min = Math.min(...values)
  const max = Math.max(...values)
  const spread = max - min
  const padding = spread === 0 ? 50 : Math.max(12, spread * 0.18)
  const low = Math.floor((min - padding) / 10) * 10
  const high = Math.ceil((max + padding) / 10) * 10

  const width = 720
  const height = 260
  const left = 48
  const right = 18
  const top = 20
  const bottom = height - 32
  const plotWidth = width - left - right
  const plotHeight = bottom - top
  const stepX = raw.length > 1 ? plotWidth / (raw.length - 1) : 0

  const points = raw.map((point, index) => ({
    ...point,
    x: raw.length > 1 ? left + stepX * index : left + plotWidth / 2,
    y: top + ((high - point.rating) / (high - low)) * plotHeight,
  }))

  const line = points
    .map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x.toFixed(2)} ${point.y.toFixed(2)}`)
    .join(' ')

  const lastPoint = points[points.length - 1]
  const firstPoint = points[0]
  const area = `${line} L ${lastPoint.x.toFixed(2)} ${bottom.toFixed(2)} L ${firstPoint.x.toFixed(2)} ${bottom.toFixed(2)} Z`

  const grid = Array.from({ length: 4 }, (_, index) => {
    const ratio = index / 3
    const value = Math.round(low + (high - low) * ratio)
    const y = top + plotHeight - ratio * plotHeight

    return { value, y }
  })

  return {
    points,
    line,
    area,
    grid,
    width,
    height,
    left,
    right: left + plotWidth,
    top,
    bottom,
    first: firstPoint,
    last: lastPoint,
  }
})

const activePoint = computed(() => {
  if (!chartData.value) return null

  const index = hoveredPoint.value ?? chartData.value.points.length - 1

  return chartData.value.points[index] ?? chartData.value.last
})

const selectHistoryFormat = (format) => {
  historyFormat.value = format
  hoveredPoint.value = null
}

const safeDate = (value) => {
  if (!value) return null

  const date = new Date(value)

  return Number.isNaN(date.getTime()) ? null : date
}

const formatShortDate = (value) => {
  const date = safeDate(value)

  if (!date) return ''

  return new Intl.DateTimeFormat('pt-PT', {
    day: '2-digit',
    month: 'short',
  }).format(date)
}

const formatFullDate = (value) => {
  const date = safeDate(value)

  if (!date) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

const formatDelta = (delta) => {
  if (delta === null || delta === undefined) return 'Início'

  return `${delta > 0 ? '+' : ''}${delta}`
}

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

      <section class="mt-6 rounded-xl border bg-card p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div>
            <h2 class="flex items-center gap-2 text-lg font-bold">
              <TrendingUp class="size-5 text-primary" />
              Evolução do rating
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
              Rating em {{ historyFormatMeta.label }} após cada partida ranked.
              <span v-if="historySummary">
                {{ historySummary.games }} {{ historySummary.games === 1 ? 'partida registada' : 'partidas registadas' }}.
              </span>
            </p>
          </div>

          <div class="flex flex-wrap gap-2">
            <button
              v-for="format in formats"
              :key="format.id"
              type="button"
              class="min-h-9 rounded-lg border px-3 text-sm font-semibold transition-colors"
              :class="
                historyFormat === format.id
                  ? 'border-primary bg-primary text-primary-foreground'
                  : 'border-border bg-background hover:border-primary/50'
              "
              @click="selectHistoryFormat(format.id)"
            >
              {{ format.label }}
            </button>
          </div>
        </div>

        <div v-if="historySummary" class="mt-4 grid gap-3 sm:grid-cols-4">
          <div class="rounded-lg border bg-background/40 p-3">
            <p class="text-xs font-semibold text-muted-foreground">Rating atual</p>
            <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ historySummary.current }}</p>
          </div>
          <div class="rounded-lg border bg-background/40 p-3">
            <p class="text-xs font-semibold text-muted-foreground">Variação no período</p>
            <p
              class="mt-1 text-2xl font-extrabold tabular-nums"
              :class="
                historySummary.change > 0
                  ? 'text-green-700'
                  : historySummary.change < 0
                    ? 'text-red-700'
                    : ''
              "
            >
              {{ formatDelta(historySummary.change) }}
            </p>
          </div>
          <div class="rounded-lg border bg-background/40 p-3">
            <p class="text-xs font-semibold text-muted-foreground">Melhor rating</p>
            <p class="mt-1 text-2xl font-extrabold tabular-nums text-primary">{{ historySummary.best }}</p>
          </div>
          <div class="rounded-lg border bg-background/40 p-3">
            <p class="text-xs font-semibold text-muted-foreground">Pior rating</p>
            <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ historySummary.worst }}</p>
          </div>
        </div>

        <div
          v-if="historySummary && chartData"
          class="mt-4 rounded-lg border bg-background/40 p-3"
        >
          <div class="mb-1 flex flex-wrap items-center justify-between gap-2 px-1">
            <p class="text-sm font-bold">
              <template v-if="activePoint">
                {{ activePoint.rating }} Elo
                <span
                  class="ml-1 text-xs font-semibold"
                  :class="
                    activePoint.delta > 0
                      ? 'text-green-700'
                      : activePoint.delta < 0
                        ? 'text-red-700'
                        : 'text-muted-foreground'
                  "
                >
                  ({{ formatDelta(activePoint.delta) }})
                </span>
              </template>
            </p>
            <p class="text-xs text-muted-foreground">
              {{ activePoint ? formatFullDate(activePoint.date) : '' }}
            </p>
          </div>

          <svg
            :viewBox="`0 0 ${chartData.width} ${chartData.height}`"
            class="h-auto w-full"
            role="img"
            :aria-label="`Gráfico da evolução do rating em ${historyFormatMeta.label}`"
          >
            <defs>
              <linearGradient id="ratingChartFill" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#7FA85C" stop-opacity="0.32" />
                <stop offset="100%" stop-color="#7FA85C" stop-opacity="0" />
              </linearGradient>
            </defs>

            <line
              v-for="line in chartData.grid"
              :key="`grid-${line.value}`"
              :x1="chartData.left"
              :x2="chartData.right"
              :y1="line.y"
              :y2="line.y"
              class="text-border"
              stroke="currentColor"
              stroke-dasharray="3 4"
            />

            <text
              v-for="line in chartData.grid"
              :key="`label-${line.value}`"
              :x="chartData.left - 8"
              :y="line.y + 4"
              text-anchor="end"
              class="text-[10px] text-muted-foreground"
              fill="currentColor"
            >
              {{ line.value }}
            </text>

            <path :d="chartData.area" fill="url(#ratingChartFill)" />

            <path
              :d="chartData.line"
              fill="none"
              stroke="#4F7A35"
              stroke-width="2.5"
              stroke-linecap="round"
              stroke-linejoin="round"
            />

            <line
              v-if="activePoint"
              :x1="activePoint.x"
              :x2="activePoint.x"
              :y1="chartData.top"
              :y2="chartData.bottom"
              class="text-primary"
              stroke="currentColor"
              stroke-opacity="0.35"
              stroke-dasharray="4 4"
            />

            <g
              v-for="(point, index) in chartData.points"
              :key="index"
              @mouseenter="hoveredPoint = index"
              @mouseleave="hoveredPoint = null"
            >
              <circle :cx="point.x" :cy="point.y" r="12" fill="transparent" />
              <circle
                :cx="point.x"
                :cy="point.y"
                :r="
                  hoveredPoint === index ||
                  (hoveredPoint === null && index === chartData.points.length - 1)
                    ? 5
                    : 3.5
                "
                fill="#FFFFFF"
                stroke="#4F7A35"
                :stroke-width="hoveredPoint === index ? 3 : 2"
              />
            </g>

            <text
              :x="chartData.first.x"
              :y="chartData.height - 8"
              text-anchor="start"
              class="text-[10px] text-muted-foreground"
              fill="currentColor"
            >
              {{ formatShortDate(chartData.first.date) }}
            </text>

            <text
              :x="chartData.last.x"
              :y="chartData.height - 8"
              text-anchor="end"
              class="text-[10px] text-muted-foreground"
              fill="currentColor"
            >
              {{ formatShortDate(chartData.last.date) }}
            </text>
          </svg>

          <p class="mt-1 px-1 text-[11px] text-muted-foreground">
            Passa o rato sobre os pontos para ver o detalhe de cada partida.
          </p>
        </div>

        <div
          v-else
          class="mt-4 rounded-lg border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
        >
          Ainda não há histórico de rating em {{ historyFormatMeta.label }}. O gráfico
          aparece depois da primeira partida ranked neste formato.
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
