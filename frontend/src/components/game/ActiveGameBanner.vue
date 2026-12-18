<script setup>
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()
const socketStore = useSocketStore()
const route = useRoute()
const router = useRouter()

const playing = ref(null) // game in progress
const waiting = ref(null) // tournament match not yet played
let timer = null

// Not needed while already on a game screen
const hidden = computed(() => route.path.startsWith('/game/'))

const askServer = () =>
  new Promise((resolve) => {
    if (!socketStore.isOnline) return resolve(null)

    socketStore.socket.timeout(5000).emit('get-my-game', {}, (error, ack) => {
      resolve(!error && ack?.gameId ? ack : null)
    })
  })

const findTournamentMatch = async () => {
  if (!authStore.isLoggedIn) return null

  try {
    const response = await axios.get(`${apiBaseURL}/games`, {
      params: { mine: 1, status: 'pending' },
    })
    const match = response.data.data.find((game) => game.tournament_id)

    if (!match) return null

    const isWhite = match.white_player.id === authStore.currentUser.id

    return { id: match.id, opponent: (isWhite ? match.black_player : match.white_player).name }
  } catch {
    return null
  }
}

const check = async () => {
  playing.value = await askServer()
  waiting.value = playing.value ? null : await findTournamentMatch()
}

const playMatch = () => {
  socketStore.socket
    .timeout(7000)
    .emit('join-tournament-game', { gameId: waiting.value.id }, (error, ack) => {
      if (error || !ack?.ok) {
        toast.error('Não foi possível entrar na partida.')
        return
      }
      router.push(`/game/${ack.gameId}`)
    })
}

// Check again when the page, the connection or the user changes
watch(
  [() => route.path, () => socketStore.identity?.id, () => authStore.currentUser?.id],
  check,
  { immediate: true },
)

onMounted(() => {
  timer = setInterval(check, 10000) // notices a tournament that just started
})

onUnmounted(() => clearInterval(timer))
</script>

<template>
  <div
    v-if="!hidden && (playing || waiting)"
    class="mx-auto mt-4 flex max-w-[1200px] flex-wrap items-center justify-between gap-3 rounded-xl border-2 border-primary bg-card px-5 py-3"
  >
    <template v-if="playing">
      <p v-if="playing.status === 'waiting'" class="font-semibold">
        Tens uma mesa à espera de oponente{{ playing.opponent ? ` contra ${playing.opponent}` : '' }}.
      </p>
      <p v-else class="font-semibold">
        Tens uma partida a decorrer{{ playing.opponent ? ` contra ${playing.opponent}` : '' }}.
      </p>
      <Button @click="router.push(`/game/${playing.gameId}`)">
        {{ playing.status === 'waiting' ? 'Voltar à mesa' : 'Voltar à partida' }}
      </Button>
    </template>

    <template v-else>
      <p class="font-semibold">A tua partida de torneio contra {{ waiting.opponent }} está pronta.</p>
      <Button :disabled="!socketStore.isOnline" @click="playMatch">Jogar</Button>
    </template>
  </div>
</template>