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
} from '@/lib/moveHistory'
import { chooseBotMove } from '@/lib/bot'
import { pieceAssetFor } from '@/lib/shopAssets'
import { pieceToneStyle } from '@/lib/shop'
import { useThemeStore } from '@/stores/theme'
import { usePreferencesStore } from '@/stores/preferences'
import { toast } from 'vue-sonner'
import {
  playMoveSound,
  playCaptureSound,
  playPromotionSound,
} from '@/lib/sounds'
import crownIcon from '@/assets/king-crown.svg'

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
  // Casual and home boards show the turn as a rounded box; the plain text is
  // kept for contexts that need the original look.
  showStatus: {
    type: Boolean,
    default: true,
  },
  statusBox: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['move'])

const themeStore = useThemeStore()
const preferencesStore = usePreferencesStore()

const cellStyle = (rowIndex, colIndex) => {
  const role = (rowIndex + colIndex) % 2 === 0 ? 'dark_square' : 'light_square'
  const image = themeStore.imageFor(role)

  if (image) {
    return { backgroundImage: `url("${image}")`, backgroundSize: 'cover', backgroundPosition: 'center' }
  }

  const color = themeStore.boardThemeColors?.[role]

  return color ? { backgroundColor: color } : undefined
}

const boardStyle = computed(() => {
  const frame = themeStore.boardThemeColors?.frame

  return frame ? { borderColor: frame } : undefined
})

const pieceRole = (cell) => {
  if (cell.color === 'white') return cell.king ? 'white_king' : 'white_piece'

  return cell.king ? 'black_king' : 'black_piece'
}

const pieceImage = (cell) => themeStore.imageFor(pieceRole(cell))

const pieceStyle = (cell) => {
  const image = pieceImage(cell)

  if (image) {
    return { backgroundImage: `url("${image}")`, backgroundSize: 'cover', backgroundPosition: 'center' }
  }

  const asset = pieceAssetFor(themeStore.pieceConfig, cell.color)

  if (asset) {
    return {
      backgroundImage: `url("${asset}")`,
      backgroundSize: 'contain',
      backgroundPosition: 'center',
      backgroundRepeat: 'no-repeat',
    }
  }

  return pieceToneStyle(themeStore.pieceConfig, cell.color) ?? undefined
}

const isPieceArt = (cell) =>
  !pieceImage(cell) && Boolean(pieceAssetFor(themeStore.pieceConfig, cell.color))

const pieceFinishClass = computed(() => {
  const finish = themeStore.pieceConfig?.finish

  if (finish === 'glossy') return 'finish-glossy'
  if (finish === 'wood') return 'finish-wood'

  return ''
})

const crownSrc = () => themeStore.kingIconUrl ?? crownIcon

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

const activeHistory = computed(() => {
  const history = props.networkState
    ? props.networkState.history
    : moveHistory.value

  return Array.isArray(history) ? history : []
})

const positionCounts = new Map([
  [getPositionKey(board.value, currentTurn.value), 1],
])

// Moves are animated with an overlay piece so captures are visible square by
// square instead of teleporting to the final destination.
const animation = ref(null)
let animationTimer = null

const prefersReducedMotion = () =>
  typeof window !== 'undefined' &&
  Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches)

const stopAnimation = () => {
  if (animationTimer !== null) {
    clearTimeout(animationTimer)
    animationTimer = null
  }

  animation.value = null
}

const animateMove = ({ fromBoard, path, captured, piece, onDone }) => {
  stopAnimation()

  if (!piece || !Array.isArray(path) || path.length < 2 || prefersReducedMotion()) {
    onDone?.()

    return
  }

  animation.value = {
    fromBoard,
    path,
    captured: Array.isArray(captured) ? captured : [],
    piece,
    index: 0,
  }

  const advance = () => {
    const current = animation.value

    if (!current) return

    if (current.index < current.path.length - 1) {
      current.index += 1
      animationTimer = setTimeout(advance, 230)

      return
    }

    animationTimer = setTimeout(() => {
      animation.value = null
      animationTimer = null
      onDone?.()
    }, 230)
  }

  animationTimer = setTimeout(advance, 120)
}

const otherColor = (color) => {
  return color === 'white' ? 'black' : 'white'
}

const colorLabel = (color) => (color === 'white' ? 'brancas' : 'pretas')

const playMoveFeedback = ({ captured = [], promoted = false }) => {
  if (promoted) {
    playPromotionSound()
    return
  }

  if (Array.isArray(captured) && captured.length > 0) {
    playCaptureSound()
    return
  }

  playMoveSound()
}

const isLocal = computed(() => props.mode === 'local')
const isNetwork = computed(() => Boolean(props.networkState))

const activeBoard = computed(() =>
  isNetwork.value ? props.networkState.board : board.value,
)

const activeTurn = computed(() =>
  isNetwork.value ? props.networkState.turn : currentTurn.value,
)

// In local two-player games the board follows whoever is about to move, so the
// active player is always shown at the bottom.
const orientation = computed(() =>
  isLocal.value && !props.readOnly
    ? activeTurn.value
    : props.playerColor,
)
const isPlayerTurn = computed(() => {
  if (animation.value) return false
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

const statusActive = computed(() => {
  if (winner.value || drawReason.value) return false

  if (isNetwork.value) {
    return (
      !props.readOnly &&
      props.networkState.status === 'playing' &&
      props.networkState.turn === props.playerColor
    )
  }

  if (isLocal.value) return true

  return currentTurn.value === props.playerColor
})

const gameStatus = computed(() => {
  if (isNetwork.value) {
    const state = props.networkState

    if (state.status === 'aborted') return 'Partida anulada.'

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

// Like Lichess, a local game does not spend clock time before the first move.
let clockStarted = false
const lowTimeWarned = { white: false, black: false }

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

  if (!clockStarted) return

  const turn = currentTurn.value
  const remaining = timeLeft.value[turn]

  if (remaining === null || remaining === undefined) return

  timeLeft.value[turn] = remaining - 1

  if (timeLeft.value[turn] > 20) {
    lowTimeWarned[turn] = false
  } else if (timeLeft.value[turn] > 0 && !lowTimeWarned[turn]) {
    lowTimeWarned[turn] = true
    toast.warning(`Restam 20 segundos às ${colorLabel(turn)}.`)
  }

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

onUnmounted(() => {
  stopClock()
  stopAnimation()
})

const finishMove = (nextBoard, move) => {
  if (isNetwork.value || winner.value || drawReason.value) return

  clockStarted = true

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

  // Keep the old board visible while the overlay piece jumps along the path;
  // the authoritative state is committed when the animation ends.
  const fromBoard = board.value
  const from = move?.from ?? move?.path?.[0] ?? null
  const piece = from ? (fromBoard[from.row]?.[from.col] ?? null) : null
  const to = move?.to ?? move?.path?.at(-1) ?? null
  const landed = to ? (nextBoard[to.row]?.[to.col] ?? null) : null
  const promoted = Boolean(piece && landed && !piece.king && landed.king)

  playMoveFeedback({ captured: move?.captured, promoted })

  animateMove({
    fromBoard,
    path: move?.path ?? [],
    captured: move?.captured ?? [],
    piece,
    onDone: () => {
      board.value = nextBoard
      selectedPath.value = []

      const key = getPositionKey(nextBoard, nextTurn)
      positionCounts.set(key, (positionCounts.get(key) ?? 0) + 1)

      currentTurn.value = nextTurn
    },
  })
}

const displayOrder = computed(() => {
  const indexes = [0, 1, 2, 3, 4, 5, 6, 7]

  return orientation.value === 'black'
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
  if (animation.value) {
    const { fromBoard, path, captured, index } = animation.value
    const preview = fromBoard.map((row) => [...row])

    // The moving piece lives in the overlay; the source square stays empty
    // and captured pieces disappear only after the jump passes them.
    preview[path[0].row][path[0].col] = null

    for (let step = 0; step < index; step += 1) {
      const square = captured[step]

      if (square) preview[square.row][square.col] = null
    }

    return preview
  }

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

const displayedIndex = (value) =>
  orientation.value === 'black' ? 7 - value : value

const movingStyle = computed(() => {
  const current = animation.value

  if (!current) return undefined

  const square = current.path[current.index]

  return {
    left: `${displayedIndex(square.col) * 12.5}%`,
    top: `${displayedIndex(square.row) * 12.5}%`,
  }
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

// Replay the opponent's move as a jump. The server sends `lastMove` with the
// full path and captured squares, so single and multiple captures animate.
let lastNetworkGameID = null
let lastNetworkMoveCount = 0
let lastNetworkBoard = null

watch(
  () => [
    props.networkState?.id,
    props.networkState?.moves,
    props.networkState?.lastMove,
  ],
  ([gameID, movesCount, lastMove]) => {
    if (!isNetwork.value) return

    const id = gameID ?? null
    const count = Number(movesCount ?? 0)

    if (lastNetworkBoard === null || id !== lastNetworkGameID) {
      lastNetworkGameID = id
      lastNetworkMoveCount = count
      lastNetworkBoard = props.networkState?.board ?? null

      return
    }

    if (count <= lastNetworkMoveCount) {
      if (!animation.value) {
        lastNetworkBoard = props.networkState?.board ?? lastNetworkBoard
      }

      return
    }

    const path = Array.isArray(lastMove?.path) ? lastMove.path : null
    const fromBoard = lastNetworkBoard

    lastNetworkMoveCount = count

    if (!fromBoard || !path || path.length < 2) {
      lastNetworkBoard = props.networkState?.board ?? lastNetworkBoard

      return
    }

    const piece = fromBoard[path[0].row]?.[path[0].col] ?? null
    const destination = path.at(-1)
    const landed = destination
      ? (props.networkState?.board?.[destination.row]?.[destination.col] ?? null)
      : null
    const promoted = Boolean(piece && landed && !piece.king && landed.king)

    playMoveFeedback({ captured: lastMove?.captured, promoted })

    animateMove({
      fromBoard,
      path,
      captured: lastMove?.captured ?? [],
      piece,
      onDone: () => {
        lastNetworkBoard = props.networkState?.board ?? lastNetworkBoard
        selectedPath.value = []
      },
    })
  },
  { immediate: true },
)

const isGameOver = computed(() => Boolean(winner.value || drawReason.value))

const resign = () => {
  if (isNetwork.value || isGameOver.value) return

  winner.value = otherColor(props.playerColor)
  drawReason.value = null
  selectedPath.value = []
  stopAnimation()
  stopClock()
}

defineExpose({
  resign,
  isGameOver,
  history: activeHistory,
  turn: activeTurn,
  status: gameStatus,
  winner,
  drawReason,
})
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
  <div v-if="showStatus" class="mb-2 mt-2 flex justify-center">
    <p
      v-if="statusBox"
      class="inline-flex items-center gap-2 rounded-full border px-5 py-2 text-sm font-bold shadow-sm transition-colors"
      :class="
        statusActive
          ? 'border-[#A9C98A] bg-[#F0F8E8] text-[#2F4A22]'
          : 'border-border bg-card text-muted-foreground'
      "
      aria-live="polite"
    >
      <span
        class="size-2 rounded-full"
        :class="statusActive ? 'bg-[#4F7A35]' : 'bg-gray-300'"
        aria-hidden="true"
      />
      {{ gameStatus }}
    </p>
    <p v-else class="text-center font-semibold" aria-live="polite">
      {{ gameStatus }}
    </p>
  </div>

  <p v-if="forca.active" class="text-center text-sm text-gray-600">
    Forçada —
    {{ forca.side === 'white' ? 'Brancas' : 'Pretas' }}:
    {{ forca.moves }}/12
  </p>
  <div class="board" :style="boardStyle">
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
        :style="cellStyle(rowIndex, colIndex)"
        :aria-pressed="isSelected(rowIndex, colIndex)"
        :aria-label="`Linha ${rowIndex + 1}, coluna ${colIndex + 1}`"
        @click="selectPiece(rowIndex, colIndex)"
      >
        <span
          v-if="preferencesStore.squareNumbers && (rowIndex + colIndex) % 2 === 0"
          class="square-number"
        >
          {{ getSquareNumber(rowIndex, colIndex) }}
        </span>

        <span
          v-if="displayBoard[rowIndex][colIndex]"
          class="piece"
          :class="[
            displayBoard[rowIndex][colIndex].color,
            pieceFinishClass,
            {
              'piece-art': isPieceArt(displayBoard[rowIndex][colIndex]),
              'must-capture': isRequiredCapturePiece(rowIndex, colIndex),
            },
          ]"
          :style="pieceStyle(displayBoard[rowIndex][colIndex])"
        >
          <img
            v-if="displayBoard[rowIndex][colIndex].king && !pieceImage(displayBoard[rowIndex][colIndex])"
            :src="crownSrc()"
            class="crown"
            alt=""
            draggable="false"
          />
        </span>
      </button>
    </div>

    <span
      v-if="animation"
      class="moving-layer"
      :style="movingStyle"
      aria-hidden="true"
    >
      <span
        class="piece"
        :class="[
          animation.piece.color,
          pieceFinishClass,
          { 'piece-art': isPieceArt(animation.piece) },
        ]"
        :style="pieceStyle(animation.piece)"
      >
        <img
          v-if="animation.piece.king && !pieceImage(animation.piece)"
          :src="crownSrc()"
          class="crown"
          alt=""
          draggable="false"
        />
      </span>
    </span>
  </div>
</template>

<style scoped>
.board {
  position: relative;
  width: 100%;
  max-width: 560px;
  margin: 20px auto;
  border: 6px solid #2F4A22;
}

.moving-layer {
  position: absolute;
  z-index: 5;
  width: 12.5%;
  height: 12.5%;
  display: grid;
  place-items: center;
  pointer-events: none;
  transition:
    left 180ms ease-in-out,
    top 180ms ease-in-out;
}

.board-row {
  display: grid;
  grid-template-columns: repeat(8, minmax(0, 1fr));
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

.piece.piece-art {
  width: 82%;
  height: 82%;
  border: 0;
  background-color: transparent;
  box-shadow: none;
}

.piece.finish-glossy {
  background-image:
    radial-gradient(circle at 32% 26%, rgb(255 255 255 / 55%), transparent 42%),
    linear-gradient(145deg, rgb(255 255 255 / 22%), rgb(0 0 0 / 18%));
  box-shadow:
    inset 0 3px 5px rgb(255 255 255 / 35%),
    inset 0 -4px 6px rgb(0 0 0 / 20%),
    0 3px 4px rgb(0 0 0 / 30%);
}

.piece.finish-wood {
  background-image: repeating-linear-gradient(
    90deg,
    rgb(0 0 0 / 8%) 0 2px,
    transparent 2px 7px
  );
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
