import { applyMove, getLegalMoves, getMaterial } from '@/lib/gamelogic'

const otherColor = (color) => (color === 'white' ? 'black' : 'white')

const pickRandom = (moves) => moves[Math.floor(Math.random() * moves.length)]

const evaluate = (board, color) => {
  const material = getMaterial(board)
  const mine = material[color]
  const theirs = material[otherColor(color)]

  let score =
    mine.pawns - theirs.pawns +
    3 * (mine.kings - theirs.kings)

  // Pawns closer to promotion are worth a little more.
  for (let row = 0; row < 8; row++) {
    for (let col = 0; col < 8; col++) {
      const piece = board[row][col]

      if (!piece || piece.king) continue

      const advance = piece.color === 'white' ? 7 - row : row
      score += (piece.color === color ? 1 : -1) * advance * 0.04
    }
  }

  return score
}

const pickBest = (scoredMoves) => {
  const best = Math.max(...scoredMoves.map((entry) => entry.score))
  const candidates = scoredMoves.filter((entry) => entry.score === best)

  return pickRandom(candidates).move
}

const chooseMediumMove = (board, color, moves) => {
  const scoredMoves = moves.map((move) => {
    const nextBoard = applyMove(board, color, move.path)
    const materialScore = nextBoard ? evaluate(nextBoard, color) : -Infinity

    return {
      move,
      score: materialScore + move.captured.length * 0.5,
    }
  })

  return pickBest(scoredMoves)
}

const chooseHardMove = (board, color, moves) => {
  let nodes = 0
  const nodeLimit = 5000

  const search = (currentBoard, turn, depth, alpha, beta) => {
    nodes++

    const legalMoves = getLegalMoves(currentBoard, turn)

    if (legalMoves.length === 0) {
      return turn === color ? -Infinity : Infinity
    }

    if (depth === 0 || nodes > nodeLimit) {
      return evaluate(currentBoard, color)
    }

    const maximizing = turn === color
    let best = maximizing ? -Infinity : Infinity

    for (const move of legalMoves) {
      const nextBoard = applyMove(currentBoard, turn, move.path)

      if (!nextBoard) continue

      const value = search(nextBoard, otherColor(turn), depth - 1, alpha, beta)

      if (maximizing) {
        best = Math.max(best, value)
        alpha = Math.max(alpha, value)
      } else {
        best = Math.min(best, value)
        beta = Math.min(beta, value)
      }

      if (beta <= alpha) break
    }

    return best
  }

  const scoredMoves = moves.map((move) => {
    const nextBoard = applyMove(board, color, move.path)
    const score = nextBoard
      ? search(nextBoard, otherColor(color), 2, -Infinity, Infinity)
      : -Infinity

    return { move, score }
  })

  return pickBest(scoredMoves)
}

export const chooseBotMove = (board, color, difficulty = 'medium') => {
  const moves = getLegalMoves(board, color)

  if (moves.length === 0) return null

  if (difficulty === 'easy') {
    return pickRandom(moves)
  }

  if (difficulty === 'hard') {
    return chooseHardMove(board, color, moves)
  }

  return chooseMediumMove(board, color, moves)
}
