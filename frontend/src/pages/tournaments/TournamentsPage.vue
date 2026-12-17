<script setup>
import { inject, ref, watch } from 'vue'
import axios from 'axios'
import FilterTabs from '@/components/FilterTabs.vue'
import { RouterLink } from 'vue-router'
import {
  CalendarDays,
  ChevronRight,
  Clock,
  Coins,
  Plus,
  RefreshCw,
  Timer,
  Trophy,
  Users,
} from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'

const authStore = useAuthStore()

const apiBaseURL = inject('apiBaseURL')

// Tab text -> status used by the API
const statuses = {
  'Abertos': 'registration',
  'A decorrer': 'running',
  'Terminados': 'finished',
  'Cancelados': 'cancelled',
}

const tab = ref('Abertos')
const tournaments = ref([])
const loading = ref(false)
const error = ref(null)

const load = async () => {
  const requested = tab.value
  loading.value = true
  error.value = null
  tournaments.value = []

  try {
    const response = await axios.get(`${apiBaseURL}/tournaments`, {
      params: { status: statuses[requested] },
    })
    // Ignore the answer if the user already changed tab
    if (requested !== tab.value) return
    tournaments.value = response.data.data
  } catch {
    if (requested !== tab.value) return
    error.value = 'Não foi possível carregar os torneios.'
  }

  loading.value = false
}

watch(tab, load, { immediate: true })

const statusLabel = (status) => {
  const labels = {
    draft: 'Rascunho',
    registration: 'Aberto',
    running: 'A decorrer',
    finished: 'Terminado',
    cancelled: 'Cancelado',
  }

  return labels[status] ?? status
}

const statusClass = (status) => {
  if (status === 'registration') return 'bg-green-100 text-green-800'
  if (status === 'running') return 'bg-primary text-primary-foreground'
  if (status === 'finished') return 'bg-secondary text-primary'
  if (status === 'cancelled') return 'bg-red-100 text-red-700'

  return 'bg-muted text-muted-foreground'
}

const participants = (tournament) => Number(tournament.participants_count) || 0

const maxPlayers = (tournament) => Number(tournament.max_players) || 0

const fillPercent = (tournament) => {
  const max = maxPlayers(tournament)

  if (max <= 0) return 0

  return Math.min(100, Math.round((participants(tournament) / max) * 100))
}

const formatDate = (value) => {
  if (!value) return null

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return null

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

const formatLabel = (tournament) => {
  if (tournament.format === 'arena') {
    const duration = Number(tournament.duration_minutes) || 0
    const time = duration >= 60 && duration % 60 === 0 ? `${duration / 60} h` : `${duration} min`

    return duration > 0 ? `Arena · ${time}` : 'Arena'
  }

  const labels = {
    single_elimination: 'Eliminação direta',
    round_robin: 'Todos contra todos',
    groups_playoff: 'Grupos + playoff',
  }

  return labels[tournament.format] ?? tournament.format
}
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-3xl font-extrabold">
          <Trophy class="size-7 text-primary" />
          Torneios
        </h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Participa em torneios de eliminação direta ou em arenas por tempo, com
          entrada em DamaCoins e prémios para os melhores classificados.
        </p>
      </div>

      <Button v-if="authStore.isAdmin" as-child>
        <RouterLink to="/tournaments/new">
          <Plus class="size-4" />
          Criar torneio
        </RouterLink>
      </Button>
    </div>

    <div class="mt-6">
      <FilterTabs v-model="tab" :options="Object.keys(statuses)" />
    </div>

    <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar torneios…</p>

    <div
      v-else-if="error"
      role="alert"
      class="mt-8 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700"
    >
      <span>{{ error }}</span>
      <Button size="sm" variant="outline" class="border-red-300" @click="load">
        <RefreshCw class="size-4" />
        Tentar novamente
      </Button>
    </div>

    <div
      v-else-if="tournaments.length === 0"
      class="mt-8 rounded-xl border border-dashed bg-card px-5 py-10 text-center"
    >
      <span class="mx-auto grid size-12 place-items-center rounded-full bg-secondary text-primary">
        <Trophy class="size-6" />
      </span>
      <p class="mt-3 font-semibold">Não há torneios em “{{ tab }}”.</p>
      <p class="mt-1 text-sm text-muted-foreground">
        Consulta outro separador ou volta a tentar dentro de momentos.
      </p>
    </div>

    <div v-else class="mt-6 grid gap-4 lg:grid-cols-2">
      <RouterLink
        v-for="tournament in tournaments"
        :key="tournament.id"
        :to="`/tournaments/${tournament.id}`"
        class="group flex flex-col rounded-xl border bg-card p-5 transition-shadow hover:shadow-sm"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h2 class="truncate text-lg font-bold transition-colors group-hover:text-primary">
              {{ tournament.name }}
            </h2>
            <p v-if="tournament.description" class="mt-1 line-clamp-2 text-sm text-muted-foreground">
              {{ tournament.description }}
            </p>
          </div>

          <span
            class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
            :class="statusClass(tournament.status)"
          >
            {{ statusLabel(tournament.status) }}
          </span>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
          <div class="rounded-lg border bg-background/40 p-3">
            <p class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
              <Users class="size-3.5" />
              Jogadores
            </p>
            <p class="mt-1 font-bold tabular-nums">
              {{ participants(tournament) }}/{{ maxPlayers(tournament) }}
            </p>
            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-muted">
              <span
                class="block h-full rounded-full bg-primary transition-all"
                :style="{ width: `${fillPercent(tournament)}%` }"
              />
            </div>
          </div>

          <div class="rounded-lg border bg-background/40 p-3">
            <p class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
              <Coins class="size-3.5" />
              Entrada / Bolsa
            </p>
            <p class="mt-1 font-bold tabular-nums">{{ tournament.entry_fee }} Ð</p>
            <p class="text-xs text-muted-foreground tabular-nums">
              Bolsa {{ tournament.prize_pool }} Ð
            </p>
          </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
          <span
            v-if="tournament.format === 'arena'"
            class="inline-flex items-center gap-1 rounded-full bg-secondary px-2 py-0.5 font-semibold text-primary"
          >
            <Timer class="size-3.5" />
            {{ formatLabel(tournament) }}
          </span>
          <span v-else class="inline-flex items-center gap-1">
            {{ formatLabel(tournament) }}
          </span>
          <span class="inline-flex items-center gap-1">
            <Clock class="size-3.5" />
            {{ timeControlLabel(tournament.time_control) }}
          </span>
          <span v-if="formatDate(tournament.starts_at)" class="inline-flex items-center gap-1">
            <CalendarDays class="size-3.5" />
            {{ formatDate(tournament.starts_at) }}
          </span>
          <span
            v-if="tournament.format === 'arena' && tournament.status === 'running' && formatDate(tournament.ends_at)"
            class="inline-flex items-center gap-1 font-semibold text-primary"
          >
            <Timer class="size-3.5" />
            Termina {{ formatDate(tournament.ends_at) }}
          </span>
          <span
            v-if="tournament.is_registered"
            class="rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-semibold text-green-800"
          >
            Inscrito
          </span>
        </div>

        <span class="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-primary">
          Ver detalhes
          <ChevronRight class="size-4" />
        </span>
      </RouterLink>
    </div>
  </div>
</template>
