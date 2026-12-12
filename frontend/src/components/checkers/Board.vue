<script setup>
import { computed, ref, watch, onWatcherCleanup } from 'vue'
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

const props = defineProps({
  playerColor: {
    type: String,
    default: 'white',
  },
})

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

const moveRows = computed(() =>
  Array.from(
    { length: Math.ceil(moveHistory.value.length / 2) },
    (_, index) => ({
      number: index + 1,
      white: moveHistory.value[index * 2],
      black: moveHistory.value[index * 2 + 1] ?? null,
    }),
  ),
)

const positionCounts = new Map([
  [getPositionKey(board.value, currentTurn.value), 1],
])

const otherColor = (color) => {
  return color === 'white' ? 'black' : 'white'
}

const isPlayerTurn = computed(() =>
  !winner.value &&
  !drawReason.value &&
  currentTurn.value === props.playerColor,
)

const gameStatus = computed(() => {
  if (winner.value) {
    return winner.value === props.playerColor
      ? 'Ganhaste!'
      : 'O computador ganhou.'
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

  return isPlayerTurn.value
    ? 'A tua vez.'
    : 'O computador está a jogar…'
})


const finishMove = (nextBoard, move) => {
  moveHistory.value.push(
  createMoveRecord(
    board.value,
    nextBoard,
    currentTurn.value,
    move,
    moveHistory.value.length + 1,
  ),
)
  const nextTurn = otherColor(currentTurn.value)

  twentyMoveCounts.value = updateTwentyMoveCounts(
    board.value,
    nextBoard,
    currentTurn.value,
    twentyMoveCounts.value,
  )

  forca.value = updateForcaState(
    nextBoard,
    currentTurn.value,
    forca.value,
  )

  board.value = nextBoard
  selectedPath.value = []

  const key = getPositionKey(nextBoard, nextTurn)
  const occurrences = positionCounts.get(key) ?? 0

  positionCounts.set(key, occurrences + 1)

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
    ? getLegalMoves(board.value, props.playerColor)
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
  if (selectedPath.value.length < 2) return board.value

  const preview = board.value.map((row) => [...row])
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

if (completedMove) {
  const nextBoard = applyMove(
    board.value,
    props.playerColor,
    nextPath,
  )

  if (nextBoard) {
    finishMove(nextBoard, completedMove)
  }
} else {
  selectedPath.value = nextPath
}

    if (isComplete) {
      // Só aplica a jogada quando o percurso estiver completo.
      const nextBoard = applyMove(
        board.value,
        props.playerColor,
        nextPath,
      )

      if (nextBoard) {
        finishMove(nextBoard)
    }
    } else {
      selectedPath.value = nextPath
    }

    return
  }

  // Depois do primeiro salto, é obrigatório continuar a captura.
  if (selectedPath.value.length > 1) return

  const piece = board.value[row][col]

  if (!piece || piece.color !== props.playerColor || isSelected(row, col)) {
    selectedPath.value = []
    return
  }

  const canMove = legalMoves.value.some((move) =>
    move.from.row === row && move.from.col === col,
  )

  selectedPath.value = canMove ? [{ row, col }] : []
}
watch(
  () => moveHistory.value.length,
  () => {
    const element = historyElement.value

    if (element) {
      element.scrollTop = element.scrollHeight
    }
  },
  { flush: 'post' },
)
watch(
  currentTurn,
  (turn) => {
    if (winner.value || drawReason.value) return

    const moves = getLegalMoves(board.value, turn)

    // Verifica primeiro se alguém perdeu.
    if (moves.length === 0) {
      winner.value = otherColor(turn)
      return
    }
    
    if (forca.value.active && forca.value.moves >= 12) 
    {
      drawReason.value = 'forca'
      return
    }

    const key = getPositionKey(board.value, turn)

    if ((positionCounts.get(key) ?? 0) >= 3) {
      drawReason.value = 'threefold_repetition'
      return
    }

    if (
      isTwentyMoveEndgame(board.value) &&
      twentyMoveCounts.value.white >= 20 &&
      twentyMoveCounts.value.black >= 20)     
      {
        drawReason.value = 'twenty_moves'
        return
      }
    if (turn === props.playerColor) return

    const timer = setTimeout(() => {
      if (
        winner.value ||
        drawReason.value ||
        currentTurn.value !== turn
      ) return

      const move = moves[Math.floor(Math.random() * moves.length)]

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
</script>

<template>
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

      <p v-if="moveHistory.length === 0" class="text-sm text-gray-600">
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

              <td :class="{ 'latest-move': row.white.number === moveHistory.length }">
                {{ formatMove(row.white) }}
              </td>

              <td :class="{ 'latest-move': row.black?.number === moveHistory.length }">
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
  border: 6px solid #374151;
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
  outline: 3px solid #2563eb;
  outline-offset: -3px;
}

.dark-square {
  background: #648572;
}

.light-square {
  background: #e3e9e2;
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
    0 0 0 4px #f97316,
    0 0 12px rgb(249 115 22 / 55%),
    0 3px 4px rgb(0 0 0 / 30%);
}

.white {
  background: #f9fafb;
  border: 3px solid #cbd5e1;
  color: #111827;
}

.black {
  background: #1f2937;
  border: 3px solid #111827;
  color: white;
}
</style>