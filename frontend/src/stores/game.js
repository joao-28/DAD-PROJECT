import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { useSocketStore } from './socket'

export const TIME_CONTROLS = [
  { id: 'none', label: 'Sem tempo', description: 'Jogo livre, sem relógio.', short: 'Sem tempo' },
  { id: 'blitz', label: 'Blitz', description: '5 minutos por jogador, sem incremento.', short: '5+0' },
  { id: 'rapid', label: 'Rapid', description: '10 minutos por jogador, +5s por jogada.', short: '10+5' },
  { id: 'classical', label: 'Classical', description: '30 minutos por jogador, sem incremento.', short: '30+0' },
]

export const timeControlLabel = (id) => {
  const match = TIME_CONTROLS.find((item) => item.id === id)

  return match ? `${match.label} ${match.short === 'Sem tempo' ? '' : match.short}`.trim() : 'Sem tempo'
}

export const useGameStore = defineStore('game', () => {
  const socketStore = useSocketStore()
  const socket = socketStore.socket

  const game = ref(null)
  const activeGameID = ref(null)
  const spectating = ref(false)
  const lastError = ref(null)
  const initialized = ref(false)

  const myID = computed(() => String(socketStore.identity?.id ?? ''))

  const myColor = computed(() => {
    if (!game.value) return null
    if (game.value.players?.white?.id === myID.value) return 'white'
    if (game.value.players?.black?.id === myID.value) return 'black'

    return null
  })

  const isSpectator = computed(() => game.value !== null && myColor.value === null)
  const isWaiting = computed(() => game.value?.status === 'waiting')
  const isPlaying = computed(() => game.value?.status === 'playing')
  const isFinished = computed(() => game.value?.status === 'finished')

  const opponentColor = computed(() =>
    myColor.value === 'white' ? 'black' : 'white',
  )

  const playerAt = (color) => game.value?.players?.[color] ?? null

  const isCurrent = (state) =>
    state !== null &&
    state !== undefined &&
    activeGameID.value !== null &&
    Number(state.id) === Number(activeGameID.value)

  const waitForConnection = () =>
    new Promise((resolve) => {
      if (socket.connected) {
        resolve()

        return
      }

      socket.once('connect', resolve)
    })

  const emitWithAck = async (event, payload) => {
    await waitForConnection()

    return new Promise((resolve) => {
      socket.emit(event, payload, (ack) => resolve(ack ?? { ok: false }))
    })
  }

  const clearError = () => {
    lastError.value = null
  }

  const reset = () => {
    game.value = null
    activeGameID.value = null
    spectating.value = false
  }

  const rejoin = () => {
    if (activeGameID.value === null) return

    socket.emit(
      spectating.value ? 'spectate' : 'join-game',
      { gameId: activeGameID.value },
      () => {},
    )
  }

  const init = () => {
    if (initialized.value) return

    initialized.value = true

    socket.on('game-change', (state) => {
      if (isCurrent(state)) game.value = state
    })

    socket.on('game-over', (state) => {
      if (isCurrent(state)) game.value = state
    })

    socket.on('game-error', (error) => {
      lastError.value = error
    })

    // A dropped connection keeps the match alive on the server; rejoin the
    // room so this client receives the authoritative state again.
    socket.on('connect', rejoin)
  }

  const createGame = async ({
    timeControl,
    preferredColor,
    isPublic = true,
    privateTable = false,
    ratingWindow = null,
  }) => {
    const ack = await emitWithAck('create-game', {
      timeControl,
      preferredColor,
      isPublic,
      private: privateTable,
      ratingWindow,
    })

    if (!ack.ok) {
      lastError.value = { code: ack.error, message: 'Não foi possível criar a partida.' }

      return null
    }

    reset()
    activeGameID.value = ack.gameId

    return ack
  }

  const joinByCode = async (code) => {
    const ack = await emitWithAck('join-by-code', { code })

    if (!ack.ok) {
      const messages = {
        code_not_found: 'Não há nenhuma mesa privada com esse código.',
        invalid_code: 'Escreve um código válido.',
      }

      lastError.value = {
        code: ack.error,
        message: messages[ack.error] ?? 'Não foi possível entrar na mesa privada.',
      }

      return false
    }

    reset()
    activeGameID.value = ack.gameId
    spectating.value = false

    return true
  }

  const findRankedGame = async (timeControl) => {
    const ack = await emitWithAck('find-ranked-game', { timeControl })

    if (!ack.ok) {
      const messages = {
        login_required: 'O ranked exige uma conta registada.',
        invalid_time_control: 'Formato ranked inválido.',
      }

      lastError.value = {
        code: ack.error,
        message: messages[ack.error] ?? 'Não foi possível entrar na fila ranked.',
      }

      return null
    }

    reset()
    activeGameID.value = ack.gameId
    spectating.value = false

    return ack.gameId
  }

  const joinGame = async (gameID) => {
    const id = Number(gameID)

    reset()
    activeGameID.value = id

    const ack = await emitWithAck('join-game', { gameId: id })

    if (ack.ok) {
      spectating.value = false

      return true
    }

    // A game that already started cannot be joined as a player: watch it.
    const spectatorAck = await emitWithAck('spectate', { gameId: id })

    if (spectatorAck.ok) {
      spectating.value = true

      return true
    }

    lastError.value = {
      code: spectatorAck.error ?? ack.error,
      message: 'Não foi possível entrar na partida.',
    }
    reset()

    return false
  }

  const spectateGame = async (gameID) => {
    const id = Number(gameID)

    reset()
    activeGameID.value = id
    spectating.value = true

    const ack = await emitWithAck('spectate', { gameId: id })

    if (!ack.ok) {
      lastError.value = { code: ack.error, message: 'Não foi possível assistir à partida.' }
      reset()

      return false
    }

    return true
  }

  const makeMove = (path) => {
    if (activeGameID.value === null) return

    socket.emit('make-move', {
      gameId: activeGameID.value,
      path: path.map((square) => ({ row: square.row, col: square.col })),
    })
  }

  const resign = () =>
    emitWithAck('resign', { gameId: activeGameID.value })

  const claimVictory = () =>
    emitWithAck('claim-victory', { gameId: activeGameID.value })

  const offerDraw = () =>
    emitWithAck('offer-draw', { gameId: activeGameID.value })

  const respondDraw = (accept) =>
    emitWithAck('respond-draw', {
      gameId: activeGameID.value,
      accept: Boolean(accept),
    })

  const cancelGame = async () => {
    const ack = await emitWithAck('cancel-game', { gameId: activeGameID.value })

    if (ack.ok) reset()

    return ack
  }

  const leaveGame = () => {
    if (activeGameID.value !== null) {
      socket.emit('leave-game', { gameId: activeGameID.value })
    }

    reset()
  }

  return {
    game,
    activeGameID,
    spectating,
    lastError,
    initialized,
    myID,
    myColor,
    isSpectator,
    isWaiting,
    isPlaying,
    isFinished,
    opponentColor,
    playerAt,
    init,
    createGame,
    findRankedGame,
    joinGame,
    joinByCode,
    spectateGame,
    makeMove,
    resign,
    claimVictory,
    offerDraw,
    respondDraw,
    cancelGame,
    leaveGame,
    clearError,
    reset,
  }
})
