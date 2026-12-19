import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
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

const restrictionMessages = {
  login_required:
    'Esta sala tem restrição de rating e só está disponível para jogadores autenticados dentro da janela.',
  outside_rating_window: 'O teu rating está fora da janela de rating desta sala.',
}

export const useGameStore = defineStore('game', () => {
  const socketStore = useSocketStore()
  const socket = socketStore.socket

  const game = ref(null)
  const activeGameID = ref(null)
  const spectating = ref(false)
  const lastError = ref(null)
  const initialized = ref(false)
  let operationVersion = 0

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

  const waitForConnection = () => {
    if (socketStore.isOnline) return Promise.resolve(true)

    return new Promise((resolve) => {
      let stop = () => {}
      const finish = (ready) => {
        clearTimeout(timer)
        stop()
        resolve(ready)
      }
      const timer = setTimeout(() => finish(false), 10000)

      stop = watch(
        () => [socketStore.isOnline, socketStore.lastError],
        ([ready, error]) => {
          if (ready) finish(true)
          else if (error) finish(false)
        },
        { flush: 'sync' },
      )
    })
  }

  const emitWithAck = async (event, payload) => {
    const attempt = operationVersion
    const ready = await waitForConnection()

    if (attempt !== operationVersion) {
      return { ok: false, error: 'request_superseded' }
    }

    if (!ready) {
      return {
        ok: false,
        error: socketStore.lastError?.code ?? 'connection_timeout',
      }
    }

    return new Promise((resolve) => {
      socket.timeout(5000).emit(event, payload, (error, ack) => {
        resolve(error ? { ok: false, error: 'request_timeout' } : ack ?? { ok: false })
      })
    })
  }

  const clearError = () => {
    lastError.value = null
  }

  const reset = () => {
    operationVersion++
    game.value = null
    activeGameID.value = null
    spectating.value = false
  }

  const rejoin = () => {
    if (activeGameID.value === null || game.value === null) return

    const id = activeGameID.value
    const attempt = operationVersion

    socket.timeout(5000).emit(
      spectating.value ? 'spectate' : 'join-game',
      { gameId: id },
      (error, ack) => {
        if (attempt !== operationVersion || activeGameID.value !== id) return

        if (error || !ack?.ok) {
          reset()
          lastError.value = {
            code: ack?.error ?? 'rejoin_timeout',
            message: 'Não foi possível recuperar a partida.',
          }
        }
      },
    )
  }

  let previousIdentityID = socketStore.identity?.id ?? null

  watch(
    () => socketStore.isOnline,
    (ready, wasReady) => {
      if (!ready) {
        if (wasReady) operationVersion++
        return
      }

      const id = String(socketStore.identity.id)

      if (previousIdentityID !== null && previousIdentityID !== id) {
        reset()
        lastError.value = {
          code: 'identity_changed',
          message: 'A identidade mudou. Volta ao lobby para escolher uma partida.',
        }
      } else {
        rejoin()
      }

      previousIdentityID = id
    },
    { flush: 'sync' },
  )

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

  }

  const createGame = async ({
    timeControl,
    preferredColor,
    isPublic = true,
    privateTable = false,
    ratingWindow = null,
  }) => {
    const attempt = operationVersion
    const ack = await emitWithAck('create-game', {
      timeControl,
      preferredColor,
      isPublic,
      private: privateTable,
      ratingWindow,
    })

    if (attempt !== operationVersion) return null

    if (!ack.ok) {
      const messages = {
        not_authenticated: 'Entra no lobby antes de criar uma partida.',
        invalid_payload: 'Não foi possível criar a partida.',
      }

      lastError.value = {
        code: ack.error,
        message: messages[ack.error] ?? 'Não foi possível criar a partida.',
      }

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
        code_not_found: 'Não há nenhuma sala privada com esse código.',
        invalid_code: 'Escreve um código válido.',
        ...restrictionMessages,
      }

      lastError.value = {
        code: ack.error,
        message: messages[ack.error] ?? 'Não foi possível entrar na sala privada.',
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
        insufficient_funds: 'Saldo insuficiente para pagar a taxa de entrada ranked.',
        registration_failed: 'Não foi possível registar a partida ranked. Tenta novamente.',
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
    const attempt = operationVersion

    const ack = await emitWithAck('join-game', { gameId: id })

    if (attempt !== operationVersion) return false

    if (ack.ok) {
      spectating.value = false

      return true
    }

    if (ack.error === 'private_game') {
      lastError.value = {
        code: ack.error,
        message: 'Esta sala é privada. Entra com o código da sala.',
      }
      reset()

      return false
    }

    if (restrictionMessages[ack.error]) {
      lastError.value = {
        code: ack.error,
        message: restrictionMessages[ack.error],
      }
      reset()

      return false
    }

    // A game that already started cannot be joined as a player: watch it.
    const spectatorAck = await emitWithAck('spectate', { gameId: id })

    if (attempt !== operationVersion) return false

    if (spectatorAck.ok) {
      spectating.value = true

      return true
    }

    lastError.value = {
      code: spectatorAck.error ?? ack.error,
      message:
        restrictionMessages[spectatorAck.error] ??
        (spectatorAck.error === 'game_not_public'
          ? 'Esta partida é privada.'
          : 'Não foi possível entrar na partida.'),
    }
    reset()

    return false
  }

  const spectateGame = async (gameID) => {
    const id = Number(gameID)

    reset()
    activeGameID.value = id
    spectating.value = true
    const attempt = operationVersion

    const ack = await emitWithAck('spectate', { gameId: id })

    if (attempt !== operationVersion) return false

    if (!ack.ok) {
      const messages = {
        game_not_public: 'Esta sala é privada. Entra com o código da sala.',
        ...restrictionMessages,
      }

      lastError.value = {
        code: ack.error,
        message: messages[ack.error] ?? 'Não foi possível assistir à partida.',
      }
      reset()

      return false
    }

    return true
  }

  const makeMove = (path) => {
    if (activeGameID.value === null || !socketStore.isOnline) return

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
    const attempt = operationVersion
    const ack = await emitWithAck('cancel-game', { gameId: activeGameID.value })

    if (ack.ok && attempt === operationVersion) reset()

    return ack
  }

  const leaveGame = () => {
    if (activeGameID.value !== null && socket.connected) {
      socket.emit('leave-game', { gameId: activeGameID.value })
    }

    reset()
  }

  // Called when the page is left through navigation. Players keep their table
  // on the server so they can resume it from the banner; spectators simply
  // leave the room and stop receiving updates.
  const detach = () => {
    if (
      spectating.value &&
      myColor.value === null &&
      activeGameID.value !== null &&
      socket.connected
    ) {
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
    detach,
    clearError,
    reset,
  }
})
