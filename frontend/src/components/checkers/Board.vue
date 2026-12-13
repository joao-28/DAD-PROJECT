<script setup>
import { computed, ref, watch, onWatcherCleanup, onMounted, onUnmounted } from 'vue'
import {
  generateBoard,
  getLegalMoves,
  applyMove,
  getPositionKey,
  isTwentyMoveEndgame,
  updateTwentyMoveCounts,
  createForcaState,
  updateForcaState
} from '@/lib/gamelogic'
import {
  getSquareNumber,
  createMoveRecord,
  formatMove,
} from '@/lib/moveHistory'
import { chooseBotMove } from '@/lib/bot'

const props = defineProps({
  playerColor: {
    type: String,
    default: 'white',
  },
  readOnly: {
    type: Boolean,
    default: false,
  },
  mode: {
    type: String,
    default: 'bot',
  },
  difficulty: {
    type: String,
    default: 'medium',
  },
  timeControl: {
    type: Object,
    default: null,
  },
  // When present, the board is controlled by the WebSocket server.
  networkState: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['move'])

const board = ref(generateBoard())
const forca = ref(createForcaState(board.value))
const selectedPath = ref([])
const currentTurn = ref('white')
const winner = ref(null)
const drawReason = ref(null)
const twentyMoveCounts = ref({
  white: 0,
  black: 0,
})
const moveHistory = ref([])
const historyElement = ref(null)

const activeHistory = computed(() => {
  const history = props.networkState
    ? props.networkState.history
    : moveHistory.value

  return Array.isArray(history) ? history : []
})

const moveRows = computed(() =>
  Array.from(
    { length: Math.ceil(activeHistory.value.length / 2) },
    (_, index) => ({
      number: index + 1,
      white: activeHistory.value[index * 2],
      black: activeHistory.value[index * 2 + 1] ?? null,
    }),
  ),
)

const positionCounts = new Map([
  [getPositionKey(board.value, currentTurn.value), 1],
])

const otherColor = (color) => {
  return color === 'white' ? 'black' : 'white'
}

const colorLabel = (color) => (color === 'white' ? 'brancas' : 'pretas')

const isLocal = computed(() => props.mode === 'local')
const isNetwork = computed(() => Boolean(props.networkState))

const activeBoard = computed(() =>
  isNetwork.value ? props.networkState.board : board.value,
)

const activeTurn = computed(() =>
  isNetwork.value ? props.networkState.turn : currentTurn.value,
)

const isPlayerTurn = computed(() => {
  if (props.readOnly) return false
  if (isNetwork.value) {
    return (
      props.networkState.status === 'playing' &&
      props.networkState.turn === props.playerColor
    )
  }

  if (winner.value || drawReason.value) return false

  return isLocal.value || currentTurn.value === props.playerColor
})

const gameStatus = computed(() => {
  if (isNetwork.value) {
    const state = props.networkState

    if (state.status === 'waiting') return 'À espera de oponente…'

    if (state.status === 'finished') {
      if (state.result === 'draw') {
        return drawStatus(state.resultReason)
      }
      if (props.readOnly) {
         return `As ${colorLabel(state.winner)} ganharam!`
      }
      return state.winner === props.playerColor
        ? 'Ganhaste!'
        : 'Perdeste.'
    }
    if (props.readOnly) {
       return `Vez das ${colorLabel(state.turn)}.`
    }
    return state.turn === props.playerColor
      ? 'A tua vez.'
      : 'Vez do oponente…'
  }

  if (winner.value) {
    if (isLocal.value) {
      return `As ${colorLabel(winner.value)} ganharam!`
    }

    return winner.value === props.playerColor
      ? 'Ganhaste!'
      : 'O bot ganhou.'
  }

  if (drawReason.value === 'threefold_repetition') {
    return 'Empate por repetição de posição.'
  }

  if (drawReason.value === 'twenty_moves') {
    return 'Empate pela regra dos 20 lances.'
  }

  if (drawReason.value === 'forca') {
    return 'Empate pela regra da forçada.'
  }

  if (isLocal.value) {
    return `Vez das ${colorLabel(currentTurn.value)}.`
  }

  return isPlayerTurn.value
    ? 'A tua vez.'
    : 'O bot está a jogar…'
})

const drawStatus = (reason) => {
  if (reason === 'threefold_repetition') {
    return 'Empate por repetição de posição.'
  }

  if (reason === 'twenty_moves') {
    return 'Empate pela regra dos 20 lances.'
  }

  if (reason === 'forca') {
    return 'Empate pela regra da forçada.'
  }

  if (reason === 'agreement') {
    return 'Empate por acordo mútuo.'
  }

  return 'Empate.'
}

const hasClock = computed(() => Boolean(props.timeControl) && !isNetwork.value)

const initialSeconds = computed(() => {
  if (!props.timeControl) return null

  return Math.max(0, Math.round(Number(props.timeControl.minutes ?? 0) * 60))
})

const timeLeft = ref({
  white: initialSeconds.value,
  black: initialSeconds.value,
})

let clockId = null

const formatClock = (color) => {
  const seconds = timeLeft.value[color]

  if (seconds === null || seconds === undefined) return '--:--'

  const safe = Math.max(0, seconds)
  const minutes = Math.floor(safe / 60)
  const rest = safe % 60

  return `${minutes}:${String(rest).padStart(2, '0')}`
}

const stopClock = () => {
  if (clockId !== null) {
    clearInterval(clockId)
    clockId = null
  }
}

const tickClock = () => {
  if (winner.value || drawReason.value) {
    stopClock()
    return
  }

  const turn = currentTurn.value
  const remaining = timeLeft.value[turn]

  if (remaining === null || remaining === undefined) return

  timeLeft.value[turn] = remaining - 1

  if (timeLeft.value[turn] <= 0) {
    timeLeft.value[turn] = 0
    winner.value = otherColor(turn)
    stopClock()
  }
}

onMounted(() => {
  if (hasClock.value) {
    clockId = setInterval(tickClock, 1000)
  }
})

onUnmounted(stopClock)

const finishMove = (nextBoard, move) => {
  if (isNetwork.value || winner.value || drawReason.value) return

  const mover = currentTurn.value
  const nextTurn = otherColor(mover)

  moveHistory.value.push(
    createMoveRecord(
      board.value,
      nextBoard,
      mover,
      move,
      moveHistory.value.length + 1,
    ),
  )

  twentyMoveCounts.value = updateTwentyMoveCounts(
    board.value,
    nextBoard,
    mover,
    twentyMoveCounts.value,
  )

  forca.value = updateForcaState(
    nextBoard,
    mover,
    forca.value,
  )

  if (hasClock.value) {
    const increment = Number(props.timeControl?.increment ?? 0)

    if (Number.isFinite(increment) && increment > 0) {
      timeLeft.value[mover] += Math.floor(increment)
    }
  }

  board.value = nextBoard
  selectedPath.value = []

  const key = getPositionKey(nextBoard, nextTurn)
  positionCounts.set(key, (positionCounts.get(key) ?? 0) + 1)

  currentTurn.value = nextTurn
}

const displayOrder = computed(() => {
  const indexes = [0, 1, 2, 3, 4, 5, 6, 7]

  return props.playerColor === 'black'
    ? indexes.reverse()
    : indexes
})

const legalMoves = computed(() =>
  isPlayerTurn.value
    ? getLegalMoves(activeBoard.value, activeTurn.value)
    : [],
)
const requiredCaptures = computed(() =>
  legalMoves.value.filter((move) => move.captured.length > 0),
)

// Conserva apenas os percursos compatíveis com os saltos escolhidos.
const availableMoves = computed(() => {
  const path = selectedPath.value

  if (path.length === 0) return []

  return legalMoves.value.filter((move) =>
    move.path.length > path.length &&
    path.every((square, index) =>
      square.row === move.path[index].row &&
      square.col === move.path[index].col,
    ),
  )
})

// Mostra a peça na posição intermédia durante a captura.
const displayBoard = computed(() => {
  const source = activeBoard.value

  if (selectedPath.value.length < 2) return source

  const preview = source.map((row) => [...row])
  const from = selectedPath.value[0]
  const to = selectedPath.value.at(-1)
  const piece = preview[from.row][from.col]

  preview[from.row][from.col] = null
  preview[to.row][to.col] = piece

  return preview
})

const isSelected = (row, col) => {
  const current = selectedPath.value.at(-1)

  return current?.row === row && current?.col === col
}
const isRequiredCapturePiece = (row, col) => {
  if (requiredCaptures.value.length === 0) return false

  // Durante uma sequência, só esta peça pode continuar.
  if (selectedPath.value.length > 1) {
    return isSelected(row, col)
  }

  return requiredCaptures.value.some(
    (move) => move.from.row === row && move.from.col === col,
  )
}

const isAvailableMove = (row, col) => {
  const nextIndex = selectedPath.value.length

  return availableMoves.value.some((move) =>
    move.path[nextIndex].row === row &&
    move.path[nextIndex].col === col,
  )
}

const selectPiece = (row, col) => {
  if (!isPlayerTurn.value) return

  const nextIndex = selectedPath.value.length

  const matchingMoves = availableMoves.value.filter((move) =>
    move.path[nextIndex].row === row &&
    move.path[nextIndex].col === col,
  )

  if (matchingMoves.length > 0) {
    const nextPath = [...selectedPath.value, { row, col }]

    const completedMove = matchingMoves.find(
      (move) => move.path.length === nextPath.length,
    )

    if (!completedMove) {
      selectedPath.value = nextPath
      return
    }

    if (isNetwork.value) {
      emit('move', nextPath)
      selectedPath.value = []
      return
    }

    const nextBoard = applyMove(
      board.value,
      currentTurn.value,
      nextPath,
    )

    if (nextBoard) {
      finishMove(nextBoard, completedMove)
    }

    return
  }

  // Depois do primeiro salto, esta peça tem de continuar.
  if (selectedPath.value.length > 1) return

  const piece = activeBoard.value[row][col]

  if (
    !piece ||
    piece.color !== activeTurn.value ||
    isSelected(row, col)
  ) {
    selectedPath.value = []
    return
  }

  const canMove = legalMoves.value.some((move) =>
    move.from.row === row && move.from.col === col,
  )

  selectedPath.value = canMove ? [{ row, col }] : []
}

watch(
  () => activeHistory.value.length,
  () => {
    const element = historyElement.value

    if (element) {
      element.scrollTop = element.scrollHeight
    }
  },
  { flush: 'post' },
)
watch(
  [currentTurn, isNetwork, () => props.mode, () => props.readOnly],
  ([turn]) => {
    // Network games are validated and advanced by the WebSocket server.
    if (isNetwork.value || props.readOnly) {
      stopClock()
      return
    }

    if (winner.value || drawReason.value) return

    const moves = getLegalMoves(board.value, turn)

    // Verifica primeiro se alguém perdeu.
    if (moves.length === 0) {
      winner.value = otherColor(turn)
      stopClock()
      return
    }

    if (forca.value.active && forca.value.moves >= 12) {
      drawReason.value = 'forca'
      stopClock()
      return
    }

    const key = getPositionKey(board.value, turn)

    if ((positionCounts.get(key) ?? 0) >= 3) {
      drawReason.value = 'threefold_repetition'
      stopClock()
      return
    }

    if (
      isTwentyMoveEndgame(board.value) &&
      twentyMoveCounts.value.white >= 20 &&
      twentyMoveCounts.value.black >= 20) {
      drawReason.value = 'twenty_moves'
      stopClock()
      return
    }

    if (isLocal.value || turn === props.playerColor) return

    const timer = setTimeout(() => {
      if 
      (
        isNetwork.value ||
        props.readOnly ||
        winner.value ||
        drawReason.value ||
        currentTurn.value !== turn
      ) 
      return

      const move = chooseBotMove(board.value, turn, props.difficulty)

      if (!move) return

      const nextBoard = applyMove(
        board.value,
        turn,
        move.path,
      )

      if (nextBoard) {
        finishMove(nextBoard, move)
      }
    }, 500)

    onWatcherCleanup(() => clearTimeout(timer))
  },
  { immediate: true },
)

// Discard any half-built selection when the authoritative state changes.
watch(
  () => [props.networkState?.turn, props.networkState?.status, props.networkState?.moves],
  () => {
    selectedPath.value = []
  },
)
</script>

<template>
  <div
    v-if="hasClock"
    class="mx-auto mb-3 flex max-w-[560px] items-center justify-between gap-3 text-sm font-semibold"
  >
    <span
      class="rounded-md border px-3 py-1 tabular-nums"
      :class="
        !winner && !drawReason && currentTurn === 'white'
          ? 'border-primary bg-secondary text-primary'
          : 'border-border text-muted-foreground'
      "
    >
      Brancas · {{ formatClock('white') }}
    </span>
    <span
      class="rounded-md border px-3 py-1 tabular-nums"
      :class="
        !winner && !drawReason && currentTurn === 'black'
          ? 'border-primary bg-secondary text-primary'
          : 'border-border text-muted-foreground'
      "
    >
      Pretas · {{ formatClock('black') }}
    </span>
  </div>
  <p class="text-center font-semibold" aria-live="polite">
    {{ gameStatus }}
  </p>

  <p v-if="forca.active" class="text-center text-sm text-gray-600">
    Forçada —
    {{ forca.side === 'white' ? 'Brancas' : 'Pretas' }}:
    {{ forca.moves }}/12
  </p>

  <div class="game-layout">
    <div class="board">
      <div v-for="rowIndex in displayOrder" :key="rowIndex" class="board-row">
        <button
          v-for="colIndex in displayOrder"
          :key="colIndex"
          type="button"
          class="cell"
          :class="{
            'dark-square': (rowIndex + colIndex) % 2 === 0,
            'light-square': (rowIndex + colIndex) % 2 !== 0,
            selected: isSelected(rowIndex, colIndex),
            'possible-move': isAvailableMove(rowIndex, colIndex),
          }"
          :aria-pressed="isSelected(rowIndex, colIndex)"
          :aria-label="`Linha ${rowIndex + 1}, coluna ${colIndex + 1}`"
          @click="selectPiece(rowIndex, colIndex)"
        >
          <span v-if="(rowIndex + colIndex) % 2 === 0" class="square-number">
            {{ getSquareNumber(rowIndex, colIndex) }}
          </span>

          <span
            v-if="displayBoard[rowIndex][colIndex]"
            class="piece"
            :class="[
              displayBoard[rowIndex][colIndex].color,
              { 'must-capture': isRequiredCapturePiece(rowIndex, colIndex) },
            ]"
          >
            <span v-if="displayBoard[rowIndex][colIndex].king">D</span>
          </span>
        </button>
      </div>
    </div>

    <aside class="move-history">
      <h2 class="font-semibold">Jogadas</h2>

      <p v-if="activeHistory.length === 0" class="text-sm text-gray-600">
        As jogadas aparecem aqui quando a partida começar.
      </p>

      <div v-else ref="historyElement" class="history-scroll">
        <table>
          <thead>
            <tr>
              <th scope="col">N.º</th>
              <th scope="col">Brancas</th>
              <th scope="col">Pretas</th>
            </tr>
          </thead>

          <tbody>
            <tr v-for="row in moveRows" :key="row.number">
              <th scope="row">{{ row.number }}</th>

              <td :class="{ 'latest-move': row.white.number === activeHistory.length }">
                {{ formatMove(row.white) }}
              </td>

              <td :class="{ 'latest-move': row.black?.number === activeHistory.length }">
                {{ row.black ? formatMove(row.black) : '—' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </aside>
  </div>
</template>

<style scoped>
.board {
  width: 100%;
  max-width: 560px;
  margin: 20px auto;
  border: 6px solid #2F4A22;
}

.board-row {
  display: grid;
  grid-template-columns: repeat(8, minmax(0, 1fr));
}

.game-layout {
  display: grid;
  grid-template-columns: minmax(0, 560px) minmax(0, 240px);
  gap: 24px;
  justify-content: center;
  align-items: start;
}

.square-number {
  position: absolute;
  top: 3px;
  left: 4px;
  font-size: 10px;
  font-weight: 600;
  color: #111827;
  pointer-events: none;
}

.move-history {
  margin-top: 20px;
  padding: 16px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: white;
}

.history-scroll {
  max-height: 520px;
  overflow: auto;
}

.move-history table {
  width: 100%;
  border-collapse: collapse;
  font-variant-numeric: tabular-nums;
}

.move-history th,
.move-history td {
  padding: 8px 6px;
  border-bottom: 1px solid #e5e7eb;
  text-align: center;
}

.latest-move {
  background: #fef3c7;
  font-weight: 600;
}

@media (max-width: 800px) {
  .game-layout {
    grid-template-columns: minmax(0, 560px);
  }
}

.cell {
  position: relative;
  aspect-ratio: 1;
  display: grid;
  place-items: center;
  border: 0;
  padding: 0;
  cursor: pointer;
}

.cell.selected {
  box-shadow: inset 0 0 0 4px #facc15;
}

.cell.possible-move::after {
  content: '';
  position: absolute;
  inset: 38%;
  border-radius: 50%;
  background: rgb(0 0 0 / 30%);
  pointer-events: none;
}

.cell:focus-visible {
  outline: 3px solid #4F7A35;
  outline-offset: -3px;
}

.dark-square {
  background: #5F8F45;
}

.light-square {
  background: #E8F2D8;
}

.piece {
  width: 72%;
  height: 72%;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-weight: bold;
  box-shadow: 0 3px 4px rgb(0 0 0 / 30%);
}

.piece.must-capture {
  box-shadow:
    0 0 0 4px #facc15,
    0 0 12px rgb(250 204 21 / 60%),
    0 3px 4px rgb(0 0 0 / 30%);
}

.piece .crown {
  display: block;
  width: 58%;
  height: auto;
  pointer-events: none;
  filter: drop-shadow(0 1px 1px rgb(0 0 0 / 35%));
}

.white {
  background: #F8FCF4;
  border: 3px solid #B9CFA6;
  color: #1F2A1B;
}

.black {
  background: #26351F;
  border: 3px solid #172012;
  color: white;
}
</style>
