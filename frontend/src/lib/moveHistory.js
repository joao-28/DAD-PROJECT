export const getSquareNumber = (row, col) => {
  if (
    !Number.isInteger(row) ||
    !Number.isInteger(col) ||
    row < 0 || row > 7 ||
    col < 0 || col > 7 ||
    (row + col) % 2 !== 0
  ) return null

  return 32 - row * 4 - Math.floor(col / 2)
}

export const createMoveRecord = (
  previousBoard,
  nextBoard,
  color,
  move,
  number,
) => {
  const piece = previousBoard[move.from.row][move.from.col]
  const nextPiece = nextBoard[move.to.row][move.to.col]

  return {
    number,
    color,
    from: { ...move.from },
    to: { ...move.to },
    path: move.path.map((square) => ({ ...square })),
    captured: move.captured.map((square) => ({ ...square })),
    promoted: !piece.king && nextPiece.king,
  }
}

export const formatMove = (move) => {
  const separator = move.captured.length > 0 ? 'x' : '-'
  const path = move.path.map(({ row, col }) => getSquareNumber(row, col))

  return path.join(separator) + (move.promoted ? ' (D)' : '')
}