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


const finishMove = (nextBoard) => {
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

    const isComplete = matchingMoves.some(
      (move) => move.path.length === nextPath.length,
    )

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
        finishMove(nextBoard)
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
  <p v-if="forca.active" class="text-center text-sm text-muted-foreground">
    Forçada —
    {{ forca.side === 'white' ? 'Brancas' : 'Pretas' }}:
    {{ forca.moves }}/12
  </p>
  <div class="board">
    <div
      v-for="rowIndex in displayOrder"
      :key="rowIndex"
      class="board-row"
    >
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
        <span
          v-if="displayBoard[rowIndex][colIndex]"
            class="piece"
              :class="[
                displayBoard[rowIndex][colIndex].color,
                {
                  'must-capture': isRequiredCapturePiece(rowIndex, colIndex),
                },
              ]">
            <span v-if="displayBoard[rowIndex][colIndex].king">D</span>
        </span>
      </button>
    </div>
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
    0 0 0 4px #4F7A35,
    0 0 12px rgb(79 122 53 / 55%),
    0 3px 4px rgb(0 0 0 / 30%);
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