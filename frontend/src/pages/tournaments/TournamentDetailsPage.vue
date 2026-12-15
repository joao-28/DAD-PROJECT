<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useSocketStore } from '@/stores/socket'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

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
  <div class="mx-auto flex max-w-[1200px] flex-col gap-5 p-5 sm:p-10">
    <RouterLink to="/tournaments" class="text-sm font-semibold">← Torneios</RouterLink>

    <p v-if="error">{{ error }}</p>
    <p v-else-if="!tournament">A carregar…</p>

    <template v-else>
      <div>
        <h1 class="text-3xl font-extrabold">{{ tournament.name }}</h1>
        <p class="text-muted-foreground">{{ tournament.description }}</p>
      </div>

      <section class="rounded-xl border bg-card p-5">
        <p>Entrada: <b>{{ tournament.entry_fee }} Ð</b></p>
        <p>Bolsa: <b>{{ tournament.prize_pool }} Ð</b></p>
        <p>
          Prémios:
          <span v-for="(percent, index) in tournament.payout_scheme" :key="index" class="mr-3">
            {{ index + 1 }}.º {{ prizeText(percent, index) }}
          </span>
        </p>

        <div v-if="tournament.status === 'registration'" class="mt-4">
          <p v-if="!authStore.isLoggedIn">
            <RouterLink to="/login" class="font-semibold underline">Entra</RouterLink>
            para te inscreveres.
          </p>
          <Button
            v-else-if="isRegistered"
            variant="outline"
            size="lg"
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

      <p v-if="tournament.status === 'cancelled'" class="font-semibold">
        Este torneio foi cancelado.
      </p>

      <section v-if="authStore.currentUser?.role === 'admin'" class="rounded-xl border bg-card p-5">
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
            class="text-red-600"
            :disabled="saving"
            @click="deleteTournament"
          >
            Eliminar
          </Button>
        </div>
      </section>

      <section v-if="tournament.games?.length" class="rounded-xl border bg-card p-5">
        <h2 class="mb-2 font-bold">Partidas</h2>
        <p v-for="game in tournament.games" :key="game.id" class="border-t py-2">
          #{{ game.id }} · Ronda {{ game.round_number }}: {{ game.white_player?.name }} vs {{ game.black_player?.name }}
          <b v-if="game.winner"> · Venceu {{ game.winner.name }}</b>
          <span v-else-if="game.status === 'finished'"> · Empate</span>
          <Button
            v-if="canPlay(game)"
            size="sm"
            class="ml-3"
            :disabled="!socketStore.isOnline"
            @click="playMatch(game)"
          >
            Jogar
          </Button>
        </p>
      </section>

      <section class="rounded-xl border bg-card p-5">
        <h2 class="mb-2 font-bold">
          Jogadores {{ tournament.participants.length }}/{{ tournament.max_players }}
        </h2>
        <p v-if="tournament.participants.length === 0">Ainda não há inscritos.</p>
        <ul>
          <li v-for="participant in tournament.participants" :key="participant.id" class="border-t py-2">
            {{ participant.user?.name }}
            <b v-if="participant.placement"> · {{ participant.placement }}.º · {{ participant.prize }} Ð</b>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>