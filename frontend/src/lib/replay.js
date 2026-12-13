import { generateBoard, getLegalMoves, applyMove } from './gamelogic'
import { createMoveRecord } from './moveHistory'

const copyBoard = (board) =>
  board.map((row) => row.map((piece) => (piece ? { ...piece } : null)))

// Position 0 is the initial board; position N is the board after move N.
export const buildReplay = (history, initialBoard = generateBoard()) => {
  if (!Array.isArray(history)) {
    throw new Error('O histórico recebido é inválido.')
  }

  const positions = [copyBoard(initialBoard)]
  const replayHistory = []

  for (const [index, record] of history.entries()) {
    const color = index % 2 === 0 ? 'white' : 'black'
    const number = index + 1

    if (
      !record ||
      record.color !== color ||
      (record.number !== undefined && record.number !== number) ||
      !Array.isArray(record.path)
    ) {
      throw new Error(`O histórico está incompleto ou fora de ordem na jogada ${number}.`)
    }

    const previousBoard = positions[index]
    const move = getLegalMoves(previousBoard, color).find((candidate) =>
      candidate.path.length === record.path.length &&
      candidate.path.every((square, step) =>
        square.row === record.path[step]?.row &&
        square.col === record.path[step]?.col,
      ),
    )

    if (!move) {
      throw new Error(`Não foi possível reconstruir a jogada ${number}.`)
    }

    const nextBoard = applyMove(previousBoard, color, move.path)

    replayHistory.push(createMoveRecord(previousBoard, nextBoard, color, move, number))
    positions.push(copyBoard(nextBoard))
  }

  return { positions, history: replayHistory }
}
