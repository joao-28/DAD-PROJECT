<script setup>
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  CalendarDays,
  Clock,
  Coins,
  Medal,
  Play,
  RefreshCw,
  Swords,
  Timer,
  Trophy,
  Users,
} from '@lucide/vue'
import { defaultAvatarFor } from '@/lib/avatars'
import { useSocketStore } from '@/stores/socket'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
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
const confirmDialog = ref(null)

let searchTimer = null
let clockId = null
let refreshId = null

const isArena = computed(() => tournament.value?.format === 'arena')

const isRegistered = computed(() =>
  tournament.value?.participants.some((p) => p.user?.id === authStore.currentUser?.id),
)

const ratingOfUser = (user) => {
  if (!user) return '—'

  const format = tournament.value?.time_control
  return user.ratings?.[format]?.rating ?? user.rating ?? '—'
}

const ratingFor = (participant) => ratingOfUser(participant.user)

const avatarFor = (user) =>
  defaultAvatarFor({
    admin: user?.role === 'admin',
    photo: user?.photo_url,
  })

const isCurrentUser = (user) => user?.id === authStore.currentUser?.id

const isWinner = (game, user) => Boolean(user && game.winner?.id === user.id)

const gamePlayerClass = (game, user) => {
  if (game.status !== 'finished') return 'font-semibold text-foreground'
  if (game.result === 'draw') return 'font-semibold text-foreground'
  if (isWinner(game, user)) return 'font-bold text-primary'
  return 'font-medium text-muted-foreground'
}

const resultLabel = (game) => {
  if (game.status === 'pending') return 'Por jogar'
  if (game.status === 'aborted') return 'Cancelada'
  if (game.result === 'draw') return '½–½'
  if (game.winner?.id === game.white_player?.id) return '1–0'
  if (game.winner?.id === game.black_player?.id) return '0–1'
  return '—'
}

const resultClass = (game) => {
  if (game.status === 'pending') return 'bg-secondary text-primary'
  if (game.status === 'aborted') return 'bg-muted text-muted-foreground'
  if (game.result === 'draw') return 'bg-[#F4E7C8] text-[#7A5B00]'
  return 'bg-primary/10 text-primary'
}

const gameGroups = computed(() => {
  const games = [...(tournament.value?.games ?? [])]

  if (isArena.value) {
    return [
      {
        key: 'arena',
        label: null,
        games: games.sort(
          (left, right) => (right.round_number ?? 0) - (left.round_number ?? 0) || right.id - left.id,
        ),
      },
    ]
  }

  const rounds = new Map()

  for (const game of games) {
    const round = game.round_number ?? 0
    if (!rounds.has(round)) rounds.set(round, [])
    rounds.get(round).push(game)
  }

  return [...rounds.entries()]
    .sort(([left], [right]) => left - right)
    .map(([round, list]) => ({
      key: `round-${round}`,
      label: `Ronda ${round}`,
      games: list.sort((left, right) => left.id - right.id),
    }))
})

const totalGames = computed(() => tournament.value?.games?.length ?? 0)

const hasRankedStandings = computed(
  () =>
    tournament.value?.status === 'finished' ||
    (isArena.value && tournament.value?.status === 'running'),
)

const rowClass = (index) => {
  if (!hasRankedStandings.value) return 'hover:bg-secondary/40'
  if (index === 0) return 'bg-[#FBF4E0] hover:bg-[#F7ECCB]'
  if (index === 1) return 'bg-[#F1F4F6] hover:bg-[#E8EDF1]'
  if (index === 2) return 'bg-[#F9EFE7] hover:bg-[#F3E4D8]'
  return 'hover:bg-secondary/40'
}

const rankBadgeClass = (index) => {
  if (!hasRankedStandings.value) return 'bg-secondary text-primary'
  if (index === 0) return 'bg-[#E9C96A] text-[#5A4300]'
  if (index === 1) return 'bg-[#D6DDE2] text-[#45525C]'
  if (index === 2) return 'bg-[#E3B58A] text-[#6B3B16]'
  return 'bg-secondary text-primary'
}

const prizePillClass = (index) => {
  if (index === 0) return 'bg-[#FBEFC4] text-[#8A6A00]'
  if (index === 1) return 'bg-[#E8ECEF] text-[#5B6770]'
  if (index === 2) return 'bg-[#F3E1D3] text-[#8A4B23]'
  return 'bg-secondary text-primary'
}

const participantStatus = (participant) => {
  if (participant.placement) return null
  if (tournament.value?.status === 'running') return 'Em prova'
  if (tournament.value?.status === 'finished') return '—'
  if (tournament.value?.status === 'cancelled') return 'Cancelado'
  return 'Inscrito'
}

const participantGridClass = computed(() =>
  isArena.value
    ? 'grid-cols-[2.25rem_minmax(0,1fr)] sm:grid-cols-[2.5rem_minmax(0,1fr)_5rem_5.5rem_6.5rem]'
    : 'grid-cols-[2.25rem_minmax(0,1fr)] sm:grid-cols-[2.5rem_minmax(0,1fr)_5rem_7rem]',
)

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

const formatLabel = (value) => {
  if (value.format === 'arena') {
    const duration = Number(value.duration_minutes) || 0

    return duration > 0 ? `Arena · ${formatDuration(duration)}` : 'Arena'
  }

  const labels = {
    single_elimination: 'Eliminação direta',
    round_robin: 'Todos contra todos',
    groups_playoff: 'Grupos + playoff',
  }

  return labels[value.format] ?? value.format ?? 'Torneio'
}

const titleBoxClass = (value) => {
  if (value.status === 'cancelled') {
    return 'border-red-200 bg-gradient-to-br from-red-50 via-red-50/70 to-white'
  }

  if (value.format === 'arena') {
    return 'border-[#E2C27C] bg-gradient-to-br from-[#FBF2DA] via-[#F7E7BD] to-[#EFD392]'
  }

  if (value.format === 'single_elimination') {
    return 'border-[#A9C99A] bg-gradient-to-br from-[#EEF6E9] via-[#E1F0D8] to-[#CFE4C1]'
  }

  if (value.format === 'round_robin') {
    return 'border-[#A8C8CF] bg-gradient-to-br from-[#EAF4F6] via-[#DCEDF0] to-[#C7E1E6]'
  }

  if (value.format === 'groups_playoff') {
    return 'border-[#C4B6DD] bg-gradient-to-br from-[#F1EDF8] via-[#E7DFF4] to-[#D9CDEB]'
  }

  return 'border-border bg-gradient-to-br from-secondary via-card to-muted'
}

const titleAccentClass = (value) => {
  if (value.format === 'arena') return 'text-[#7A5B00]'
  if (value.format === 'round_robin') return 'text-[#2F6F78]'
  if (value.format === 'groups_playoff') return 'text-[#5B3E8C]'

  return 'text-primary'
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

const askCancelTournament = () => {
  confirmDialog.value = {
    title: 'Cancelar torneio?',
    message: 'O torneio será cancelado e as entradas serão devolvidas.',
    confirmLabel: 'Cancelar torneio',
    action: 'cancel',
  }
}

const askDeleteTournament = () => {
  confirmDialog.value = {
    title: 'Eliminar torneio?',
    message: 'O torneio será eliminado permanentemente. Não é possível anular.',
    confirmLabel: 'Eliminar',
    action: 'delete',
  }
}

const closeConfirmDialog = () => {
  confirmDialog.value = null
}

const confirmDialogAction = async () => {
  const action = confirmDialog.value?.action
  confirmDialog.value = null

  if (action === 'cancel') await cancelTournament()
  if (action === 'delete') await deleteTournament()
}

const cancelTournament = async () => {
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
      <section
        class="relative mt-4 overflow-hidden rounded-2xl border p-5 shadow-sm sm:p-6"
        :class="titleBoxClass(tournament)"
      >
        <span
          class="pointer-events-none absolute -right-12 -top-16 size-44 rounded-full bg-white/30"
          aria-hidden="true"
        />
        <span
          class="pointer-events-none absolute -bottom-20 right-24 size-36 rounded-full bg-white/20"
          aria-hidden="true"
        />

        <div class="relative flex flex-wrap items-start justify-between gap-4">
          <div class="flex min-w-0 items-start gap-3.5">
            <span
              class="grid size-12 shrink-0 place-items-center rounded-2xl border border-white/70 bg-white/65 shadow-sm backdrop-blur-sm"
            >
              <Trophy class="size-6" :class="titleAccentClass(tournament)" />
            </span>

            <div class="min-w-0">
              <span
                class="inline-flex rounded-full border border-white/70 bg-white/60 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide"
                :class="titleAccentClass(tournament)"
              >
                {{ formatLabel(tournament) }}
              </span>
              <h1 class="mt-1.5 break-words text-3xl font-extrabold">
                {{ tournament.name }}
              </h1>
              <p v-if="tournament.description" class="mt-2 max-w-2xl text-sm text-foreground/75 sm:text-base">
                {{ tournament.description }}
              </p>
            </div>
          </div>

          <div class="flex shrink-0 items-center gap-2">
            <span
              class="rounded-full px-3 py-1 text-xs font-semibold shadow-sm ring-1 ring-black/5"
              :class="statusClass(tournament.status)"
            >
              {{ statusLabel(tournament.status) }}
            </span>
          </div>
        </div>
      </section>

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
            @click="askCancelTournament"
          >
            Cancelar torneio
          </Button>
          <Button
            v-if="tournament.status === 'cancelled' || (tournament.status !== 'finished' && tournament.status !== 'running' && tournament.participants.length === 0)"
            variant="outline"
            class="border-red-300 text-red-600"
            :disabled="saving"
            @click="askDeleteTournament"
          >
            Eliminar
          </Button>
        </div>
      </section>

      <section v-if="totalGames > 0" class="mt-4 overflow-hidden rounded-xl border bg-card">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/30 px-5 py-3.5">
          <h2 class="flex items-center gap-2 font-bold">
            <Swords class="size-5 text-primary" />
            Partidas
            <span class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-bold text-primary">
              {{ totalGames }}
            </span>
          </h2>
          <span class="text-xs text-muted-foreground">
            {{ isArena ? 'Partidas da arena por ordem de realização' : 'Emparelhamentos por ronda' }}
          </span>
        </div>

        <div class="space-y-5 p-4 sm:p-5">
          <div v-for="group in gameGroups" :key="group.key">
            <div v-if="group.label" class="mb-2 flex items-center gap-2">
              <span class="rounded-full bg-secondary px-2.5 py-0.5 text-[11px] font-bold text-primary">
                {{ group.label }}
              </span>
              <span class="text-[11px] text-muted-foreground">
                {{ group.games.length }} {{ group.games.length === 1 ? 'partida' : 'partidas' }}
              </span>
            </div>

            <div class="space-y-2">
              <article
                v-for="game in group.games"
                :key="game.id"
                class="rounded-xl border bg-background/70 px-3 py-2.5 transition-colors hover:border-primary/40 hover:bg-secondary/20"
              >
                <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                  <span
                    v-if="isArena"
                    class="grid h-8 min-w-8 shrink-0 place-items-center rounded-lg bg-secondary px-1.5 text-[11px] font-bold text-primary"
                    :title="`Partida ${game.round_number}`"
                  >
                    #{{ game.round_number }}
                  </span>

                  <div class="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                      <span
                        class="size-3 shrink-0 rounded-[3px] border border-[#B9CFA6] bg-white shadow-sm"
                        title="Brancas"
                        aria-label="Brancas"
                      />
                      <div class="min-w-0">
                        <p class="truncate text-sm" :class="gamePlayerClass(game, game.white_player)">
                          {{ game.white_player?.name ?? '—' }}
                        </p>
                        <p class="text-[11px] tabular-nums text-muted-foreground">
                          Rating {{ ratingOfUser(game.white_player) }}
                        </p>
                      </div>
                    </div>

                    <span
                      class="min-w-[4.75rem] rounded-lg px-2 py-1 text-center text-[11px] font-extrabold tabular-nums"
                      :class="resultClass(game)"
                    >
                      {{ resultLabel(game) }}
                    </span>

                    <div class="flex min-w-0 items-center justify-end gap-2 text-right">
                      <div class="min-w-0">
                        <p class="truncate text-sm" :class="gamePlayerClass(game, game.black_player)">
                          {{ game.black_player?.name ?? '—' }}
                        </p>
                        <p class="text-[11px] tabular-nums text-muted-foreground">
                          Rating {{ ratingOfUser(game.black_player) }}
                        </p>
                      </div>
                      <span
                        class="size-3 shrink-0 rounded-[3px] border border-black/50 bg-[#26351F] shadow-sm"
                        title="Pretas"
                        aria-label="Pretas"
                      />
                    </div>
                  </div>

                  <div class="flex shrink-0 items-center gap-2">
                    <span
                      v-if="!isArena"
                      class="hidden text-[11px] tabular-nums text-muted-foreground sm:inline"
                    >
                      #{{ game.id }}
                    </span>
                    <Button
                      v-if="canPlay(game)"
                      size="sm"
                      :disabled="!socketStore.isOnline"
                      @click="playMatch(game)"
                    >
                      <Play class="size-4" />
                      Jogar
                    </Button>
                  </div>
                </div>
              </article>
            </div>
          </div>
        </div>
      </section>

      <section class="mt-4 overflow-hidden rounded-xl border bg-card">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/30 px-5 py-3.5">
          <h2 class="flex items-center gap-2 font-bold">
            <Users class="size-5 text-primary" />
            {{ isArena ? 'Classificação' : 'Jogadores' }}
            <span class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-bold text-primary">
              {{ tournament.participants.length }}/{{ tournament.max_players }}
            </span>
          </h2>
          <span class="text-xs text-muted-foreground">
            {{
              isArena
                ? 'Vitória 2 pts · Empate 1 pt · Derrota 0 pts'
                : `Rating ${timeControlLabel(tournament.time_control)}`
            }}
          </span>
        </div>

        <p v-if="tournament.participants.length === 0" class="px-5 py-8 text-center text-sm text-muted-foreground">
          Ainda não há inscritos.
        </p>

        <template v-else>
          <div
            class="hidden items-center gap-3 border-b bg-background/60 px-4 py-2 text-[10px] font-bold uppercase tracking-wider text-muted-foreground sm:grid"
            :class="participantGridClass"
          >
            <span class="text-center">#</span>
            <span>Jogador</span>
            <span class="text-right">Rating</span>
            <span v-if="isArena" class="text-right">Pontos</span>
            <span class="text-right">
              {{ tournament.status === 'finished' ? 'Prémio' : 'Estado' }}
            </span>
          </div>

          <ul class="divide-y">
            <li
              v-for="(participant, index) in sortedParticipants"
              :key="participant.id"
              class="grid items-center gap-3 px-4 py-3 transition-colors"
              :class="[participantGridClass, rowClass(index)]"
            >
              <span
                class="grid size-8 place-items-center rounded-full text-xs font-extrabold tabular-nums"
                :class="rankBadgeClass(index)"
              >
                {{ index + 1 }}
              </span>

              <div class="flex min-w-0 items-center gap-2.5">
                <img
                  :src="avatarFor(participant.user)"
                  alt=""
                  aria-hidden="true"
                  class="size-9 shrink-0 rounded-full border border-[#B9CFA6] object-cover"
                />
                <div class="min-w-0">
                  <p class="flex min-w-0 items-center gap-1.5 text-sm font-semibold">
                    <span class="truncate">{{ participant.user?.name ?? 'Jogador' }}</span>
                    <span
                      v-if="isCurrentUser(participant.user)"
                      class="shrink-0 rounded-full bg-primary/10 px-1.5 py-0.5 text-[10px] font-bold text-primary"
                    >
                      tu
                    </span>
                  </p>
                  <p class="text-[11px] text-muted-foreground sm:hidden">
                    Rating {{ ratingFor(participant) }}
                    <span v-if="isArena">
                      · {{ participant.wins ?? 0 }} vitórias · {{ participant.score ?? 0 }} pts
                    </span>
                    <span v-if="participant.placement">
                      · {{ participant.placement }}.º · {{ participant.prize }} Ð
                    </span>
                  </p>
                  <p v-if="isArena" class="hidden text-[11px] text-muted-foreground sm:block">
                    {{ participant.wins ?? 0 }} vitórias
                  </p>
                  <p v-else-if="participant.seed" class="hidden text-[11px] text-muted-foreground sm:block">
                    Cabeça de série {{ participant.seed }}
                  </p>
                </div>
              </div>

              <span class="hidden text-right text-sm font-semibold tabular-nums sm:block">
                {{ ratingFor(participant) }}
              </span>

              <span v-if="isArena" class="hidden justify-end sm:flex">
                <span class="rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-extrabold tabular-nums text-primary">
                  {{ participant.score ?? 0 }} pts
                </span>
              </span>

              <span class="hidden justify-end sm:flex">
                <span
                  v-if="participant.placement"
                  class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-bold tabular-nums"
                  :class="prizePillClass(index)"
                >
                  <Medal class="size-3.5" />
                  {{ participant.placement }}.º · {{ participant.prize }} Ð
                </span>
                <span v-else class="text-[11px] font-medium text-muted-foreground">
                  {{ participantStatus(participant) }}
                </span>
              </span>
            </li>
          </ul>
        </template>
      </section>
    </template>

    <ConfirmDialog
      :open="confirmDialog !== null"
      :title="confirmDialog?.title ?? ''"
      :message="confirmDialog?.message ?? ''"
      :confirm-label="confirmDialog?.confirmLabel ?? 'Confirmar'"
      @confirm="confirmDialogAction"
      @cancel="closeConfirmDialog"
    />
  </div>
</template>
