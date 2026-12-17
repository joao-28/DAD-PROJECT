<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  CalendarDays,
  Clock,
  Coins,
  Play,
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

const isRegistered = computed(() =>
  tournament.value?.participants.some((p) => p.user?.id === authStore.currentUser?.id),
)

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

onMounted(() => {
  socketStore.init()
  load()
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

        <span
          class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold"
          :class="statusClass(tournament.status)"
        >
          {{ statusLabel(tournament.status) }}
        </span>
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
        </div>

        <div v-if="tournament.status === 'registration'" class="border-t pt-4">
          <div v-if="!authStore.isLoggedIn" class="flex flex-wrap items-center gap-2 text-sm">
            <Button as-child size="xs" variant="outline" class="border-foreground/25">
              <RouterLink to="/login">Entra</RouterLink>
            </Button>
            <span>para te inscreveres.</span>
          </div>
          <Button
            v-else-if="isRegistered"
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
            Iniciar torneio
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
                #{{ game.id }} · Ronda {{ game.round_number }}
              </p>
              <p class="mt-0.5 text-muted-foreground">
                {{ game.white_player?.name }} vs {{ game.black_player?.name }}
                <span v-if="game.winner" class="font-semibold text-primary">
                  · Venceu {{ game.winner.name }}
                </span>
                <span v-else-if="game.status === 'finished'" class="font-semibold">
                  · Empate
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
          Jogadores {{ tournament.participants.length }}/{{ tournament.max_players }}
        </h2>

        <p v-if="tournament.participants.length === 0" class="text-sm text-muted-foreground">
          Ainda não há inscritos.
        </p>

        <ul v-else class="divide-y">
          <li
            v-for="participant in tournament.participants"
            :key="participant.id"
            class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
          >
            <span class="font-semibold">{{ participant.user?.name }}</span>
            <span
              v-if="participant.placement"
              class="rounded-full bg-secondary px-2.5 py-0.5 text-xs font-semibold text-primary"
            >
              {{ participant.placement }}.º · {{ participant.prize }} Ð
            </span>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>
