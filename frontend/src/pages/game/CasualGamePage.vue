<script setup>
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import { Button } from '@/components/ui/button'
import { toast } from 'vue-sonner'
import Board from '@/components/checkers/Board.vue'
import MatchLayout from '@/components/game/MatchLayout.vue'
import PlayerBar from '@/components/game/PlayerBar.vue'
import GameResultDialog from '@/components/game/GameResultDialog.vue'
import { timeControlLabel, useGameStore } from '@/stores/game'
import { useSocketStore } from '@/stores/socket'
import { useAuthStore } from '@/stores/auth'
import { useAPIStore } from '@/stores/api'
import GameReplay from '@/components/checkers/GameReplay.vue'
import MoveHistory from '@/components/checkers/MoveHistory.vue'
import GameChat from '@/components/game/GameChat.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { copyText } from '@/lib/clipboard'
import handshakeIcon from '@/assets/handshake.svg'
import redFlagIcon from '@/assets/red-flag-waving.svg'

const apiBaseURL = inject('apiBaseURL')
const route = useRoute()
const router = useRouter()
const socketStore = useSocketStore()
const gameStore = useGameStore()
const authStore = useAuthStore()
const apiStore = useAPIStore()

const loading = ref(true)
const now = ref(Date.now())
let clockId = null

const game = computed(() => gameStore.game)
const reviewing = ref(false)
const resignOpen = ref(false)
const cancelOpen = ref(false)
const resultDismissed = ref(false)
const ratingDelta = ref(null)
let ratingTimer = null

// The server owns the game clocks. Calibrate every incoming state against
// `serverTime` so client clock skew never turns a fresh clock into `0:00`.
const serverOffset = ref(0)
const serverNow = () => now.value + serverOffset.value

watch(
  () => game.value?.serverTime,
  (serverTime) => {
    if (typeof serverTime === 'number' && Number.isFinite(serverTime)) {
      serverOffset.value = serverTime - Date.now()
    }
  },
  { immediate: true },
)

watch(
  [() => game.value?.id, () => game.value?.status],
  ([id, status], previous) => {
    reviewing.value = false

    if (id !== previous?.[0] || status !== 'finished') {
      resultDismissed.value = false
      ratingDelta.value = null

      if (ratingTimer !== null) {
        clearTimeout(ratingTimer)
        ratingTimer = null
      }
    }
  },
)
const myColor = computed(() => gameStore.myColor)
const isPlayer = computed(() => myColor.value !== null)
const isRanked = computed(() => Boolean(game.value?.rated))
const isTournament = computed(() => game.value?.mode === 'tournament')

const topColor = computed(() =>
  gameStore.isSpectator ? 'black' : gameStore.opponentColor,
)
const bottomColor = computed(() =>
  gameStore.isSpectator ? 'white' : myColor.value,
)

const playerName = (color) => {
  const player = gameStore.playerAt(color)

  if (!player) return 'À espera de oponente'

  return `${player.name}${player.guest ? ' (convidado)' : ''}`
}

const playerGuest = (color) => Boolean(gameStore.playerAt(color)?.guest)

const playerAdmin = (color) => {
  const player = gameStore.playerAt(color)

  return (
    String(player?.id ?? '') === gameStore.myID &&
    authStore.isAdmin
  )
}

const playerPhoto = (color) => {
  const player = gameStore.playerAt(color)

  if (!player) return null

  if (String(player.id) === gameStore.myID && authStore.currentUser?.photo_url) {
    return authStore.currentUser.photo_url
  }

  return player.photo_url ?? null
}

const formatTime = (seconds) => {
  if (seconds === null || seconds === undefined) return null

  const safe = Math.max(0, Math.floor(seconds))
  const minutes = Math.floor(safe / 60)

  return `${minutes}:${String(safe % 60).padStart(2, '0')}`
}

const remainingFor = (color) => {
  const state = game.value

  if (!state?.timeLeft) return null

  const base = state.timeLeft[color] ?? 0

  if (
    state.status !== 'playing' ||
    state.turn !== color ||
    !state.turnStartedAt
  ) {
    return base
  }

  const elapsed = (serverNow() - state.turnStartedAt) / 1000

  return Math.max(0, base - elapsed)
}

const topTime = computed(() => formatTime(remainingFor(topColor.value)))
const bottomTime = computed(() => formatTime(remainingFor(bottomColor.value)))

const isLowTime = (color) => {
  const seconds = remainingFor(color)

  return seconds !== null && seconds > 0 && seconds <= 20
}

const myClock = computed(() => {
  const color = gameStore.myColor

  if (!isPlayer.value || !color) return null

  return remainingFor(color)
})

const lowTimeWarned = ref(false)

watch(
  myClock,
  (seconds) => {
    if (seconds === null) return

    if (seconds > 20) {
      lowTimeWarned.value = false
      return
    }

    if (seconds <= 20 && seconds > 0 && !lowTimeWarned.value) {
      lowTimeWarned.value = true
      toast.warning('Restam 20 segundos no teu relógio.')
    }
  },
  { flush: 'post' },
)

const title = computed(() => {
  if (!game.value) return 'Partida casual'
  if (isTournament.value) return gameStore.isSpectator ? 'A assistir · Torneio' : 'Partida de torneio'
  if (gameStore.isSpectator) return isRanked.value ? 'A assistir · Ranked' : 'A assistir · Casual'

  return isRanked.value ? 'Partida ranked' : 'Partida casual'
})

const details = computed(() => {
  if (!game.value) return ''

  const base = timeControlLabel(game.value.timeControl)
  if (isTournament.value) return `${base} · Torneio · Altera o rating`
  
  const ratingNote =
    game.value.ratingWindow === null || game.value.ratingWindow === undefined
      ? 'Rating livre'
      : `Rating ±${game.value.ratingWindow}`

  if (gameStore.isSpectator) {
    return `${base} · ${isRanked.value ? 'Ranked' : 'Casual'} · Estás a assistir`
  }

  return isRanked.value
    ? `${base} · Ranked · Altera o rating`
    : `${base} · Sem entrada · ${ratingNote}`
})

const copyCode = async () => {
  if (!game.value?.joinCode) return

  if (await copyText(game.value.joinCode)) {
    toast.success('Código da sala copiado.')
  } else {
    toast.error('Não foi possível copiar o código.')
  }
}

const isTurn = (color) =>
  game.value?.status === 'playing' && game.value?.turn === color

const drawOfferIsMine = computed(() => {
  const offer = game.value?.drawOffer

  return offer !== null && offer !== undefined && String(offer) === gameStore.myID
})

const drawOfferIsIncoming = computed(() => {
  const offer = game.value?.drawOffer

  return (
    isPlayer.value &&
    offer !== null &&
    offer !== undefined &&
    String(offer) !== gameStore.myID
  )
})

const opponentAbandoned = computed(() => {
  const state = game.value

  if (!isPlayer.value || state?.status !== 'playing' || !state.abandoned) return false

  return state.abandoned.color === gameStore.opponentColor
})

const opponentDisconnected = computed(() => {
  const state = game.value

  if (!isPlayer.value || state?.status !== 'playing' || opponentAbandoned.value) {
    return false
  }

  return Boolean(state.disconnected?.[gameStore.opponentColor])
})

const claimVictory = async () => {
  const ack = await gameStore.claimVictory()

  if (!ack.ok) toast.error('Não foi possível reclamar a vitória.')
}

const reasonLabel = (reason) => {
  const labels = {
    capture_all: 'todas as peças capturadas',
    blocked: 'sem jogadas legais',
    resign: 'desistência',
    timeout: 'tempo esgotado',
    agreement: 'acordo mútuo',
    abandonment: 'abandono do adversário',
    forca: 'regra da forçada',
    threefold_repetition: 'repetição de posição',
    twenty_moves: 'regra dos 20 lances',
  }

  return labels[reason] ?? reason ?? ''
}

const resultText = computed(() => {
  const state = game.value

  if (!state || state.status !== 'finished') return ''

  if (state.result === 'draw') {
    return `Empate — ${reasonLabel(state.resultReason)}.`
  }

  const suffix = state.resultReason
    ? ` (${reasonLabel(state.resultReason)})`
    : ''

  if (gameStore.isSpectator) {
    const winnerLabel = state.winner === 'white' ? 'Brancas' : 'Pretas'

    return `${winnerLabel} ganharam${suffix}.`
  }

  return state.winner === myColor.value
    ? `Ganhaste${suffix}.`
    : `Perdeste${suffix}.`
})

const capitalize = (text) => (text ? `${text[0].toUpperCase()}${text.slice(1)}` : '')

const resultOutcome = computed(() => {
  const state = game.value

  if (!state || state.status !== 'finished') return 'win'
  if (state.result === 'draw') return 'draw'
  if (!isPlayer.value) return 'neutral'

  return state.winner === myColor.value ? 'win' : 'loss'
})

const resultTitle = computed(() => {
  const state = game.value

  if (!state || state.status !== 'finished') return ''
  if (state.result === 'draw') return 'Empate'

  if (!isPlayer.value) {
    return state.winner === 'white' ? 'Vitória das Brancas' : 'Vitória das Pretas'
  }

  return state.winner === myColor.value ? 'Vitória' : 'Derrota'
})

const resultSubtitle = computed(() => {
  const state = game.value

  if (!state || state.status !== 'finished') return ''
  if (state.result === 'draw') return 'A partida terminou em igualdade.'

  if (!isPlayer.value) {
    return state.winner === 'white'
      ? 'As brancas venceram a partida.'
      : 'As pretas venceram a partida.'
  }

  return state.winner === myColor.value ? 'Ganhaste a partida!' : 'Perdeste a partida.'
})

const resultReason = computed(() => {
  const state = game.value

  if (!state || state.status !== 'finished' || !state.resultReason) return ''

  return capitalize(reasonLabel(state.resultReason))
})

const resultStats = computed(() => {
  const state = game.value

  if (!state || state.status !== 'finished') return []

  const stats = [
    { label: 'Jogadas', value: String(state.moves ?? 0) },
    { label: 'Tempo', value: timeControlLabel(state.timeControl) },
  ]

  if (isPlayer.value) {
    stats.push({ label: 'Oponente', value: playerName(gameStore.opponentColor) })
  } else {
    stats.push({ label: 'Brancas', value: playerName('white') })
    stats.push({ label: 'Pretas', value: playerName('black') })
  }

  return stats
})

const closeResult = () => {
  resultDismissed.value = true
}

const reviewFromResult = () => {
  resultDismissed.value = true
  reviewing.value = true
}

const loadRatingDelta = (databaseID, isCurrent) => {
  if (ratingTimer !== null) clearTimeout(ratingTimer)

  let attempts = 0

  const attempt = async () => {
    ratingTimer = null

    if (!isCurrent()) return

    try {
      const response = await axios.get(`${apiBaseURL}/games/${databaseID}`)

      if (!isCurrent()) return

      const data = response.data.data ?? response.data
      const delta = data?.rating_delta

      if (
        Number(data?.id) === Number(databaseID) &&
        data?.status === 'finished' &&
        typeof delta === 'number' &&
        Number.isFinite(delta)
      ) {
        ratingDelta.value = delta
        return
      }
    } catch {
      // Voltar a tentar se houver uma falha temporária.
    }

    attempts += 1

    if (isCurrent() && attempts < 4) {
      ratingTimer = setTimeout(attempt, 800)
    }
  }

  ratingTimer = setTimeout(attempt, 500)
}

const abortedMessage = computed(() => {
  const state = game.value

  if (state?.status !== 'aborted') return ''

  if (state.resultReason === 'first_move_timeout') {
    return 'Partida anulada: a primeira jogada não foi feita nos 10 segundos iniciais.'
  }

  return 'Partida anulada.'
})

const statusMessage = computed(() => {
  const state = game.value

  if (!state) return ''

  if (state.status === 'waiting') {
    if (isRanked.value) {
      return isPlayer.value ? 'À procura de oponente…' : 'À espera de oponente.'
    }

    return isPlayer.value
      ? 'À espera que alguém entre na tua sala.'
      : 'À espera de oponente.'
  }

  if (state.status === 'playing') {
    return state.turn === myColor.value ? 'A tua vez.' : 'Vez do oponente.'
  }

  if (state.status === 'aborted') return abortedMessage.value

  return resultText.value
})

const isMyTurn = computed(() => {
  const state = game.value

  return (
    state?.status === 'playing' &&
    isPlayer.value &&
    state.turn === myColor.value
  )
})

// Lichess-style grace: the clock is frozen until the first move. The player to
// move sees the remaining seconds of that free window.
const firstMoveSeconds = computed(() => {
  const state = game.value

  if (
    state?.status !== 'playing' ||
    state.moves > 0 ||
    !state.firstMoveDeadline
  ) {
    return null
  }

  return Math.max(0, Math.ceil((state.firstMoveDeadline - serverNow()) / 1000))
})

const turnMessage = computed(() => {
  const state = game.value

  if (!state) return ''

  if (state.status === 'waiting') {
    return isPlayer.value ? 'À espera de um oponente…' : 'À espera de oponente.'
  }

  if (state.status === 'aborted') return abortedMessage.value

  if (state.status === 'finished') return resultText.value

  if (firstMoveSeconds.value !== null) {
    const seconds = firstMoveSeconds.value

    if (isMyTurn.value) {
      return `Primeira jogada · ${seconds}s para jogar`
    }

    if (!isPlayer.value) {
      return `Primeira jogada · ${seconds}s`
    }

    return `A aguardar a primeira jogada do oponente · ${seconds}s`
  }

  if (gameStore.isSpectator) {
    return `Vez das ${state.turn === 'white' ? 'brancas' : 'pretas'}`
  }

  return state.turn === myColor.value ? 'A tua vez' : 'Vez do oponente'
})

const statusLabel = computed(() => {
  const state = game.value

  if (!state) return ''

  if (state.status === 'playing') {
    if (firstMoveSeconds.value !== null) {
      return `A decorrer · 1.ª jogada em ${firstMoveSeconds.value}s`
    }

    return 'A decorrer'
  }

  if (state.status === 'waiting') return 'À espera'
  if (state.status === 'aborted') return 'Anulada'

  return 'Terminada'
})

const moveRows = computed(() => {
  const state = game.value

  if (!state) return []

  const rows = [
    { label: 'Estado', value: statusLabel.value },
    { label: 'Jogadas', value: String(state.moves) },
    { label: 'Tempo', value: timeControlLabel(state.timeControl) },
  ]

  if (isRanked.value) {
    const current = authStore.currentUser?.ratings?.[state.timeControl]

    if (current) {
      rows.push({
        label: 'Rating',
        value: `${current.rating}${current.is_provisional ? ' (provisório)' : ''}`,
      })
    }
  }

  return rows
})

const onMove = (path) => {
  gameStore.makeMove(path)
}

const resign = () => {
  resignOpen.value = true
}

const confirmResign = async () => {
  resignOpen.value = false

  const ack = await gameStore.resign()

  if (!ack.ok) toast.error('Não foi possível desistir.')
}

const offerDraw = async () => {
  const ack = await gameStore.offerDraw()

  if (ack.ok) {
    toast.success('Proposta de empate enviada.')
  } else {
    toast.error('Não foi possível propor empate.')
  }
}

const respondDraw = async (accept) => {
  const ack = await gameStore.respondDraw(accept)

  if (!ack.ok) toast.error('Não foi possível responder ao empate.')
}

const cancelTable = () => {
  cancelOpen.value = true
}

const confirmCancelTable = async () => {
  cancelOpen.value = false

  const ack = await gameStore.cancelGame()

  if (ack.ok) {
    router.push(isRanked.value ? '/game' : '/play')
  } else {
    toast.error('Não foi possível cancelar a sala.')
  }
}

const backToLobby = () => {
  const target = isRanked.value ? '/game' : '/play'

  gameStore.leaveGame()
  router.push(target)
}

const leaveFromResult = () => {
  backToLobby()
}

const enter = async () => {
  const id = Number(route.params.id)

  lowTimeWarned.value = false

  if (!Number.isFinite(id) || id <= 0) {
    loading.value = false

    return
  }

  const wantsToSpectate = route.query.spectator === '1'
  const ok = wantsToSpectate
    ? await gameStore.spectateGame(id)
    : await gameStore.joinGame(id)

  loading.value = false

  if (!ok && !gameStore.lastError?.message) {
    toast.error('Não foi possível entrar na partida.')
  }
}

onMounted(() => {
  socketStore.init()
  gameStore.init()
  enter()

  clockId = setInterval(() => {
    now.value = Date.now()
  }, 250)
})

onUnmounted(() => {
  if (clockId !== null) clearInterval(clockId)

  if (ratingTimer !== null) {
    clearTimeout(ratingTimer)
    ratingTimer = null
  }

  gameStore.detach()
})

// React to direct navigation between two games without remounting the page.
watch(
  () => route.params.id,
  (id, previous) => {
    if (id !== previous) enter()
  },
)

// Surface server-side rejections (illegal move, wrong turn, ...).
watch(
  () => gameStore.lastError,
  (error) => {
    if (error?.message) toast.error(error.message)
  },
)

// Ranked games change the player's Elo on the server. Refresh the cached user
// so the header and the ranking page show the new value.
watch(
  [
    () => game.value?.id,
    () => game.value?.dbGameID,
    () => game.value?.status,
    () => game.value?.settled,
    () => authStore.currentUser?.id,
    () => authStore.isLoggedIn,
    () => isRanked.value,
    () => myColor.value,
  ],
  async ([liveID, databaseID, status, settled, userID], previous, onCleanup) => {
    ratingDelta.value = null
    let active = true

    onCleanup(() => {
      active = false

      if (ratingTimer !== null) {
        clearTimeout(ratingTimer)
        ratingTimer = null
      }
    })

    if (
      status !== 'finished' ||
      settled !== true ||
      !isRanked.value ||
      !isPlayer.value ||
      !authStore.isLoggedIn ||
      !/^[1-9]\d*$/.test(String(databaseID ?? ''))
    ) {
      return
    }

    const isCurrent = () =>
      active &&
      Number(game.value?.id) === Number(liveID) &&
      Number(game.value?.dbGameID) === Number(databaseID) &&
      game.value?.status === 'finished' &&
      game.value?.settled === true &&
      isRanked.value &&
      isPlayer.value &&
      authStore.isLoggedIn &&
      String(authStore.currentUser?.id) === String(userID)

    loadRatingDelta(databaseID, isCurrent)

    try {
      const response = await apiStore.getAuthUser()

      if (isCurrent()) {
        authStore.currentUser = response.data.data ?? response.data
      }
    } catch {
      // Manter o perfil atual se a atualização falhar.
    }
  },
  { immediate: true },
)
</script>

<template>
  <div v-if="loading" class="mx-auto max-w-xl px-4 py-16 text-center text-muted-foreground">
    A entrar na partida…
  </div>

  <div
    v-else-if="!game"
    class="mx-auto max-w-xl px-4 py-16 text-center"
  >
    <p class="text-lg font-bold">Partida indisponível</p>
    <p class="mt-2 text-sm text-muted-foreground">
      {{ gameStore.lastError?.message ?? 'Pode já ter terminado ou o servidor de jogo está inacessível.' }}
    </p>
    <Button class="mt-6" @click="backToLobby">Voltar ao lobby</Button>
  </div>

  <MatchLayout v-else :title="title" :details="details">
    <template #summary>
      <dl class="border-t">
        <div
          v-for="row in moveRows"
          :key="row.label"
          class="flex justify-between gap-3 border-b py-2.5 text-sm last:border-b-0"
        >
          <dt :class="{ 'font-bold': row.bold }">{{ row.label }}</dt>
          <dd :class="row.bold ? 'font-bold' : 'text-muted-foreground'">
            {{ row.value }}
          </dd>
        </div>
      </dl>
    </template>

    <template #board>
  <PlayerBar
    :name="playerName(topColor)"
    :time="reviewing ? null : topTime"
    :color="topColor"
    :guest="playerGuest(topColor)"
    :admin="playerAdmin(topColor)"
    :photo="playerPhoto(topColor)"
    :low="!reviewing && isLowTime(topColor)"
    :active="!reviewing && isTurn(topColor)"
  />

  <GameReplay
    v-if="reviewing"
    :history="game.history"
    :player-color="bottomColor"
  />

  <template v-else>
    <div class="mx-auto mb-1 mt-2 flex max-w-[560px] justify-center">
      <div
        role="status"
        aria-live="polite"
        class="inline-flex items-center gap-2 rounded-full border px-5 py-2 text-sm font-bold shadow-sm transition-colors"
        :class="
          isMyTurn
            ? 'border-[#A9C98A] bg-[#F0F8E8] text-[#2F4A22]'
            : 'border-border bg-card text-muted-foreground'
        "
      >
        <span
          class="size-2 rounded-full"
          :class="isMyTurn ? 'bg-[#4F7A35]' : 'bg-gray-300'"
          aria-hidden="true"
        />
        {{ turnMessage }}
      </div>
    </div>

    <Board
      :player-color="bottomColor"
      :network-state="game"
      :read-only="!isPlayer"
      :show-status="false"
      @move="onMove"
    />
  </template>

  <PlayerBar
    :name="playerName(bottomColor)"
    :time="reviewing ? null : bottomTime"
    :color="bottomColor"
    :guest="playerGuest(bottomColor)"
    :admin="playerAdmin(bottomColor)"
    :photo="playerPhoto(bottomColor)"
    :low="!reviewing && isLowTime(bottomColor)"
    :active="!reviewing && isTurn(bottomColor)"
  />
</template>

    <template #notice>
      <div
        v-if="game.status === 'waiting'"
        role="status"
        class="rounded-xl border border-[#A9C98A] bg-[#F0F8E8] px-4 py-3.5 text-center text-sm font-semibold text-[#2F4A22]"
      >
        {{ statusMessage }}
        <span
          v-if="!isRanked && !game.joinCode"
          class="mt-2 block text-sm font-normal"
        >
          Partilha o endereço desta página com o teu adversário.
        </span>
      </div>

      <div
        v-else-if="opponentAbandoned"
        role="status"
        class="flex flex-wrap items-center gap-3 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3.5 text-sm font-semibold"
      >
        O adversário abandonou a partida. Podes reclamar a vitória.
        <Button size="sm" @click="claimVictory">Reclamar vitória</Button>
      </div>

      <div
        v-else-if="opponentDisconnected"
        role="status"
        class="rounded-xl border px-4 py-3.5 text-sm font-semibold text-muted-foreground"
      >
        O adversário perdeu a ligação. A aguardar que volte…
      </div>

      <div
        v-else-if="game.status === 'finished' || game.status === 'aborted'"
        role="status"
        class="rounded-xl border px-4 py-3.5 text-sm font-semibold"
        :class="
          game.status === 'aborted'
            ? 'border-[#E0C9A0] bg-[#FBF4E6] text-[#6B4E16]'
            : 'border-[#A9C98A] bg-[#F0F8E8] text-[#2F4A22]'
        "
      >
        {{ statusMessage }}
      </div>

      <div
        v-else-if="drawOfferIsIncoming"
        role="status"
        class="flex flex-wrap items-center gap-3 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3.5 text-sm font-semibold"
      >
        O oponente propõe empate.
        <span class="flex gap-2">
          <Button size="sm" @click="respondDraw(true)">Aceitar</Button>
          <Button size="sm" variant="outline" @click="respondDraw(false)">
            Recusar
          </Button>
        </span>
      </div>

      <div
        v-else-if="drawOfferIsMine"
        role="status"
        class="rounded-xl border px-4 py-3.5 text-sm font-semibold text-muted-foreground"
      >
        Proposta de empate enviada. À espera de resposta…
      </div>
    </template>

    <MoveHistory :history="game.history ?? []" />

    <GameChat :game-id="game.id" />

    <div
      v-if="isPlayer && game.joinCode"
      class="rounded-xl border border-dashed bg-card p-4 text-sm"
    >
      <p class="font-semibold">Código da sala</p>
      <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
        <strong class="text-lg tracking-widest">{{ game.joinCode }}</strong>
        <Button size="sm" variant="outline" class="border-foreground" @click="copyCode">
          Copiar código
        </Button>
      </div>
      <p class="mt-1 text-xs text-muted-foreground">
        Continua visível enquanto a sala existir.
      </p>
    </div>

    <template #actions>
      <template v-if="game.status === 'waiting' && isPlayer">
        <Button size="lg" variant="outline" class="border-foreground" @click="cancelTable">
          Cancelar sala
        </Button>
      </template>

      <template v-else-if="game.status === 'playing' && isPlayer">
        <Button
          size="lg"
          variant="outline"
          class="border-foreground hover:border-[#E5C15C] hover:bg-[#FEF3C7] hover:text-[#5C4508] hover:[&_img]:brightness-0"
          :disabled="game.drawOffer !== null && game.drawOffer !== undefined"
          @click="offerDraw"
        >
          <img :src="handshakeIcon" alt="" aria-hidden="true" class="size-4 transition-[filter]" />
          Propor empate
        </Button>
        <Button
          size="lg"
          variant="outline"
          class="border-foreground hover:border-red-700 hover:bg-red-600 hover:text-white hover:[&_img]:brightness-0 hover:[&_img]:invert"
          @click="resign"
        >
          <img :src="redFlagIcon" alt="" aria-hidden="true" class="size-4 transition-[filter]" />
          Desistir
        </Button>
      </template>

      <Button
        v-if="game.status === 'finished'"
        size="lg"
        variant="outline"
        :disabled="!Array.isArray(game.history)"
        @click="reviewing = !reviewing"
      >
        {{ reviewing ? 'Voltar ao resultado' : 'Rever o jogo' }}
      </Button>
      <Button
        v-if="game.status === 'finished' || game.status === 'aborted' || !isPlayer"
        size="lg"
        @click="backToLobby"
      >
        Voltar ao lobby
      </Button>
    </template>
  </MatchLayout>

  <ConfirmDialog
    :open="resignOpen"
    @confirm="confirmResign"
    @cancel="resignOpen = false"
  />

  <ConfirmDialog
    :open="cancelOpen"
    title="Cancelar sala?"
    message="Tens a certeza que queres cancelar esta sala? O oponente deixará de a poder encontrar."
    confirm-label="Cancelar sala"
    cancel-label="Manter sala"
    @confirm="confirmCancelTable"
    @cancel="cancelOpen = false"
  />

  <GameResultDialog
    :open="game?.status === 'finished' && !resultDismissed"
    :outcome="resultOutcome"
    :title="resultTitle"
    :subtitle="resultSubtitle"
    :reason="resultReason"
    :stats="resultStats"
    :rating-delta="ratingDelta"
    primary-label="Rever o jogo"
    secondary-label="Voltar ao lobby"
    @close="closeResult"
    @primary="reviewFromResult"
    @secondary="leaveFromResult"
  />
</template>
