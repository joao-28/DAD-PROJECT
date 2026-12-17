<script setup>
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  CalendarDays,
  Clock,
  Coins,
  Play,
  RefreshCw,
  Timer,
  Trophy,
  Users,
} from '@lucide/vue'
import { useSocketStore } from '@/stores/socket'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const socketStore = useSocketStore()

const id = route.params.id // the number in /tournaments/2

const tournament = ref(null)
const error = ref(null)
const saving = ref(false)
const searching = ref(false)
const now = ref(Date.now())

let searchTimer = null
let clockId = null
let refreshId = null

const isArena = computed(() => tournament.value?.format === 'arena')

const isRegistered = computed(() =>
  tournament.value?.participants.some((p) => p.user?.id === authStore.currentUser?.id),
)

const ratingFor = (participant) => {
  const format = tournament.value?.time_control
  return participant.user?.ratings?.[format]?.rating ?? participant.user?.rating ?? '—'
}

const sortedParticipants = computed(() => {
  const list = [...(tournament.value?.participants ?? [])]

  if (isArena.value) {
    return list.sort(
      (left, right) =>
        (right.score ?? 0) - (left.score ?? 0) ||
        (right.wins ?? 0) - (left.wins ?? 0) ||
        (left.seed ?? 9999) - (right.seed ?? 9999) ||
        left.id - right.id,
    )
  }

  return list.sort((left, right) => {
    if (left.placement && right.placement) return left.placement - right.placement
    if (left.placement) return -1
    if (right.placement) return 1
    return (left.seed ?? 9999) - (right.seed ?? 9999) || left.id - right.id
  })
})

const remainingMs = computed(() => {
  if (!isArena.value || !tournament.value?.ends_at) return null

  return Math.max(0, new Date(tournament.value.ends_at).getTime() - now.value)
})

const countdownLabel = computed(() => {
  if (remainingMs.value === null) return null

  const totalSeconds = Math.floor(remainingMs.value / 1000)
  const hours = Math.floor(totalSeconds / 3600)
  const minutes = Math.floor((totalSeconds % 3600) / 60)
  const seconds = totalSeconds % 60
  const pad = (value) => String(value).padStart(2, '0')

  return hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${minutes}:${pad(seconds)}`
})

const formatDuration = (minutes) => {
  const value = Number(minutes) || 0

  if (value >= 60 && value % 60 === 0) return `${value / 60} h`

  return `${value} min`
}

const errorMessage = (exception, fallback) => {
  const errors = exception?.response?.data?.errors
  const first = errors ? Object.values(errors).flat()[0] : null
  return first ?? exception?.response?.data?.message ?? fallback
}

// Same calculation as the server, so the values match what is paid
const prizeText = (percent, index) => {
  const prize = tournament.value.prize_pool * percent / 100

  // The two semi-final losers share third place
  if (index === 2 && tournament.value.format === 'single_elimination') {
    return `${Math.floor(prize / 2)} Ð cada`
  }

  return `${Math.floor(prize)} Ð`
}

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

const formatDate = (value) => {
  if (!value) return null

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return null

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

const fillPercent = computed(() => {
  const max = Number(tournament.value?.max_players) || 0
  const count = tournament.value?.participants?.length ?? 0

  if (max <= 0) return 0

  return Math.min(100, Math.round((count / max) * 100))
})

const load = async () => {
  try {
    const response = await axios.get(`${apiBaseURL}/tournaments/${id}`)
    tournament.value = response.data.data

    if (tournament.value.status !== 'running' && searching.value) {
      stopSearching()
    }
  } catch (exception) {
    error.value = errorMessage(exception, 'Não foi possível carregar o torneio.')
  }
}

// Updates the balance shown in the header
const refreshWallet = async () => {
  const response = await axios.get(`${apiBaseURL}/wallet`)
  authStore.currentUser.wallet = response.data.data
}

// action is 'post' (join) or 'delete' (leave)
const changeRegistration = async (action, successMessage) => {
  saving.value = true

  try {
    await axios[action](`${apiBaseURL}/tournaments/${id}/register`)
    toast.success(successMessage)
    await load()
    await refreshWallet()
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível concluir o pedido.'))
  } finally {
    saving.value = false
  }
}

const startTournament = async () => {
  saving.value = true

  try {
    const response = await axios.post(`${apiBaseURL}/tournaments/${id}/start`)
    tournament.value = response.data.data
    toast.success('Torneio iniciado!')
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível iniciar o torneio.'))
  } finally {
    saving.value = false
  }
}

const cancelTournament = async () => {
  if (!window.confirm('Cancelar o torneio e devolver as entradas?')) return

  saving.value = true

  try {
    const response = await axios.post(`${apiBaseURL}/tournaments/${id}/cancel`)
    tournament.value = response.data.data
    toast.success('Torneio cancelado.')
    await refreshWallet()
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível cancelar o torneio.'))
  } finally {
    saving.value = false
  }
}

const deleteTournament = async () => {
  if (!window.confirm('Eliminar o torneio? Não é possível anular.')) return

  saving.value = true

  try {
    await axios.delete(`${apiBaseURL}/tournaments/${id}`)
    toast.success('Torneio eliminado.')
    router.push('/tournaments')
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível eliminar o torneio.'))
  } finally {
    saving.value = false
  }
}

const canPlay = (game) =>
  game.status === 'pending' &&
  [game.white_player?.id, game.black_player?.id].includes(authStore.currentUser?.id)

const playMatch = (game) => {
  socketStore.socket
    .timeout(7000)
    .emit('join-tournament-game', { gameId: game.id }, (error, ack) => {
      if (error || !ack?.ok) {
        toast.error('Não foi possível entrar na partida.')
        return
      }
      router.push(`/game/${ack.gameId}`)
    })
}

const stopSearching = () => {
  searching.value = false

  if (searchTimer !== null) {
    clearTimeout(searchTimer)
    searchTimer = null
  }
}

const searchForMatch = async () => {
  if (searching.value) return

  searching.value = true

  try {
    const response = await axios.post(`${apiBaseURL}/tournaments/${id}/pair`)
    const gameId = response.data?.data?.game_id

    if (gameId) {
      stopSearching()
      playMatch({ id: gameId })
      return
    }

    searchTimer = setTimeout(searchForMatch, 3000)
  } catch (exception) {
    stopSearching()
    toast.error(errorMessage(exception, 'Não foi possível procurar partida.'))
    await load()
  }
}

watch(remainingMs, (value) => {
  if (value === 0 && tournament.value?.status === 'running') load()
})

onMounted(() => {
  socketStore.init()
  load()
  clockId = setInterval(() => {
    now.value = Date.now()
  }, 1000)
  refreshId = setInterval(() => {
    if (
      tournament.value?.format === 'arena' &&
      tournament.value?.status === 'running' &&
      !saving.value &&
      !searching.value
    ) {
      load()
    }
  }, 5000)
})

onUnmounted(() => {
  stopSearching()

  if (clockId !== null) clearInterval(clockId)
  if (refreshId !== null) clearInterval(refreshId)
})
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-10">
    <Button as-child size="sm" variant="outline" class="border-foreground/25">
      <RouterLink to="/tournaments">← Torneios</RouterLink>
    </Button>

    <div
      v-if="error"
      role="alert"
      class="mt-6 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700"
    >
      {{ error }}
    </div>
    <p v-else-if="!tournament" class="mt-6 text-sm text-muted-foreground">A carregar…</p>

    <template v-else>
      <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
          <h1 class="flex items-center gap-2 text-3xl font-extrabold">
            <Trophy class="size-7 shrink-0 text-primary" />
            <span class="break-words">{{ tournament.name }}</span>
          </h1>
          <p v-if="tournament.description" class="mt-2 max-w-2xl text-muted-foreground">
            {{ tournament.description }}
          </p>
        </div>

        <div class="flex shrink-0 items-center gap-2">
          <span
            v-if="isArena"
            class="rounded-full bg-secondary px-3 py-1 text-xs font-semibold text-primary"
          >
            Arena
          </span>
          <span
            class="rounded-full px-3 py-1 text-xs font-semibold"
            :class="statusClass(tournament.status)"
          >
            {{ statusLabel(tournament.status) }}
          </span>
        </div>
      </div>

      <section class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <article class="rounded-xl border bg-card p-4">
          <p class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
            <Coins class="size-4 text-primary" />
            Entrada
          </p>
          <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ tournament.entry_fee }} Ð</p>
        </article>

        <article class="rounded-xl border bg-card p-4">
          <p class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
            <Trophy class="size-4 text-primary" />
            Bolsa
          </p>
          <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ tournament.prize_pool }} Ð</p>
        </article>

        <article class="rounded-xl border bg-card p-4">
          <p class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
            <Clock class="size-4 text-primary" />
            Ritmo
          </p>
          <p class="mt-2 font-bold">{{ timeControlLabel(tournament.time_control) }}</p>
        </article>

        <article class="rounded-xl border bg-card p-4">
          <p class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
            <Users class="size-4 text-primary" />
            Participantes
          </p>
          <p class="mt-2 text-2xl font-extrabold tabular-nums">
            {{ tournament.participants.length }}/{{ tournament.max_players }}
          </p>
          <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-muted">
            <span class="block h-full rounded-full bg-primary" :style="{ width: `${fillPercent}%` }" />
          </div>
        </article>
      </section>

      <section class="mt-4 flex flex-col gap-4 rounded-xl border bg-card p-5">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
          <div>
            <p class="text-xs font-semibold text-muted-foreground">Prémios</p>
            <div class="mt-1 flex flex-wrap gap-2">
              <span
                v-for="(percent, index) in tournament.payout_scheme"
                :key="index"
                class="rounded-full bg-secondary px-2.5 py-1 text-xs font-semibold text-primary"
              >
                {{ index + 1 }}.º · {{ prizeText(percent, index) }}
              </span>
            </div>
          </div>

          <div v-if="formatDate(tournament.starts_at)">
            <p class="text-xs font-semibold text-muted-foreground">Início</p>
            <p class="mt-1 inline-flex items-center gap-1.5 font-semibold">
              <CalendarDays class="size-4 text-primary" />
              {{ formatDate(tournament.starts_at) }}
            </p>
          </div>

          <div v-if="isArena && tournament.duration_minutes">
            <p class="text-xs font-semibold text-muted-foreground">Duração</p>
            <p class="mt-1 inline-flex items-center gap-1.5 font-semibold">
              <Timer class="size-4 text-primary" />
              {{ formatDuration(tournament.duration_minutes) }}
            </p>
          </div>

          <div v-if="isArena && tournament.status === 'running' && countdownLabel">
            <p class="text-xs font-semibold text-muted-foreground">Termina em</p>
            <p class="mt-1 inline-flex items-center gap-1.5 font-extrabold tabular-nums text-primary">
              <Clock class="size-4" />
              {{ countdownLabel }}
            </p>
          </div>

          <div v-else-if="isArena && formatDate(tournament.ends_at)">
            <p class="text-xs font-semibold text-muted-foreground">Fim</p>
            <p class="mt-1 inline-flex items-center gap-1.5 font-semibold">
              <CalendarDays class="size-4 text-primary" />
              {{ formatDate(tournament.ends_at) }}
            </p>
          </div>
        </div>

        <div
          v-if="tournament.status === 'registration' || (isArena && tournament.status === 'running')"
          class="border-t pt-4"
        >
          <div v-if="!authStore.isLoggedIn" class="flex flex-wrap items-center gap-2 text-sm">
            <Button as-child size="xs" variant="outline" class="border-foreground/25">
              <RouterLink to="/login">Entra</RouterLink>
            </Button>
            <span>para {{ tournament.status === 'registration' ? 'te inscreveres' : 'entrares na arena' }}.</span>
          </div>
          <template v-else-if="tournament.status === 'registration'">
            <Button
              v-if="isRegistered"
              variant="outline"
              size="lg"
              class="border-foreground"
              :disabled="saving"
              @click="changeRegistration('delete', 'Saíste do torneio.')"
            >
              Sair do torneio
            </Button>
            <Button
              v-else
              size="lg"
              :disabled="saving"
              @click="changeRegistration('post', 'Inscrição feita!')"
            >
              Inscrever-me
            </Button>
          </template>
          <template v-else>
            <div v-if="!isRegistered" class="flex flex-wrap items-center gap-3">
              <Button
                size="lg"
                :disabled="saving"
                @click="changeRegistration('post', 'Entraste na arena!')"
              >
                Entrar na arena
              </Button>
              <span class="text-sm text-muted-foreground">
                Podes entrar a qualquer momento enquanto a arena decorre.
              </span>
            </div>
            <div v-else class="flex flex-wrap items-center gap-3">
              <Button
                size="lg"
                :disabled="searching || !socketStore.isOnline"
                @click="searchForMatch"
              >
                <RefreshCw v-if="searching" class="size-4 animate-spin" />
                <Play v-else class="size-4" />
                {{ searching ? 'À procura de adversário…' : 'Procurar partida' }}
              </Button>
              <span class="text-sm text-muted-foreground">
                Vitória vale 2 pontos · Empate 1 ponto. Joga quantas partidas conseguires até ao fim.
              </span>
            </div>
          </template>
        </div>
      </section>

      <p
        v-if="tournament.status === 'cancelled'"
        class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700"
      >
        Este torneio foi cancelado.
      </p>

      <section v-if="authStore.isAdmin" class="mt-4 rounded-xl border bg-card p-5">
        <h2 class="mb-3 font-bold">Administração</h2>
        <div class="flex flex-wrap gap-3">
          <Button
            v-if="tournament.status === 'registration'"
            :disabled="saving"
            @click="startTournament"
          >
            {{ isArena ? 'Iniciar arena' : 'Iniciar torneio' }}
          </Button>
          <Button
            v-if="['draft', 'registration', 'running'].includes(tournament.status)"
            variant="outline"
            :disabled="saving"
            @click="cancelTournament"
          >
            Cancelar torneio
          </Button>
          <Button
            v-if="tournament.status === 'cancelled' || (tournament.status !== 'finished' && tournament.status !== 'running' && tournament.participants.length === 0)"
            variant="outline"
            class="border-red-300 text-red-600"
            :disabled="saving"
            @click="deleteTournament"
          >
            Eliminar
          </Button>
        </div>
      </section>

      <section v-if="tournament.games?.length" class="mt-4 rounded-xl border bg-card p-5">
        <h2 class="mb-3 font-bold">Partidas</h2>
        <ul class="divide-y">
          <li
            v-for="game in tournament.games"
            :key="game.id"
            class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
          >
            <div>
              <p class="font-semibold">
                #{{ game.id }} ·
                {{ isArena ? `Partida ${game.round_number}` : `Ronda ${game.round_number}` }}
              </p>
              <p class="mt-0.5 text-muted-foreground">
                {{ game.white_player?.name }} vs {{ game.black_player?.name }}
                <span v-if="game.winner" class="font-semibold text-primary">
                  · Venceu {{ game.winner.name }}
                </span>
                <span v-else-if="game.status === 'finished'" class="font-semibold">
                  · Empate
                </span>
                <span v-else-if="game.status === 'pending'" class="font-semibold">
                  · Por jogar
                </span>
                <span v-else-if="game.status === 'aborted'" class="font-semibold">
                  · Cancelada
                </span>
              </p>
            </div>

            <Button
              v-if="canPlay(game)"
              size="sm"
              :disabled="!socketStore.isOnline"
              @click="playMatch(game)"
            >
              <Play class="size-4" />
              Jogar
            </Button>
          </li>
        </ul>
      </section>

      <section class="mt-4 rounded-xl border bg-card p-5">
        <h2 class="mb-3 flex items-center gap-2 font-bold">
          <Users class="size-5 text-primary" />
          {{ isArena ? 'Classificação' : 'Jogadores' }} {{ tournament.participants.length }}/{{ tournament.max_players }}
        </h2>

        <p v-if="tournament.participants.length === 0" class="text-sm text-muted-foreground">
          Ainda não há inscritos.
        </p>

        <ul v-else class="divide-y">
          <li
            v-for="(participant, index) in sortedParticipants"
            :key="participant.id"
            class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
          >
            <div class="flex min-w-0 items-center gap-2.5">
              <span
                v-if="isArena"
                class="grid size-6 shrink-0 place-items-center rounded-full text-xs font-extrabold tabular-nums"
                :class="
                  index === 0
                    ? 'bg-[#E9C96A] text-[#5A4300]'
                    : index === 1
                      ? 'bg-[#D6DDE2] text-[#45525C]'
                      : index === 2
                        ? 'bg-[#E3B58A] text-[#6B3B16]'
                        : 'bg-secondary text-primary'
                "
              >
                {{ index + 1 }}
              </span>
              <div class="min-w-0">
                <p class="truncate font-semibold">{{ participant.user?.name }}</p>
                <p class="text-xs text-muted-foreground">
                  Rating {{ ratingFor(participant) }}
                  <span v-if="isArena"> · {{ participant.wins ?? 0 }} vitórias</span>
                </p>
              </div>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-2">
              <span
                v-if="isArena"
                class="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-extrabold tabular-nums text-primary"
              >
                {{ participant.score ?? 0 }} pts
              </span>
              <span
                v-if="participant.placement"
                class="rounded-full bg-secondary px-2.5 py-0.5 text-xs font-semibold text-primary"
              >
                {{ participant.placement }}.º · {{ participant.prize }} Ð
              </span>
            </div>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>
