export const generateBoard = () => {
  const board = []

  for (let row = 0; row < 8; row++) {
    const line = []

    for (let col = 0; col < 8; col++) {
      let piece = null

      const isDarkSquare = (row + col) % 2 === 0

      if (isDarkSquare) {
        if (row < 3) {
          piece = { color: 'black', king: false }
        } else if (row > 4) {
          piece = { color: 'white', king: false }
        }
      }

      line.push(piece)
    }

    board.push(line)
  }

  return board
}

// Verifica se as coordenadas pertencem ao tabuleiro.
export const isInsideBoard = (row, col) => {
  return (
    Number.isInteger(row) &&
    Number.isInteger(col) &&
    row >= 0 &&
    row < 8 &&
    col >= 0 &&
    col < 8
  )
}

// Calcula movimentos simples de um peão, sem capturas.
export const getSimpleMoves = (board, row, col) => {
  if (!isInsideBoard(row, col)) return []

  const piece = board[row][col]

  // Uma casa vazia ou uma dama não é tratada por esta função.
  if (!piece || piece.king) return []

  const direction = piece.color === 'white' ? -1 : 1
  const moves = []

  // Analisa as duas diagonais da frente.
  for (const colOffset of [-1, 1]) {
    const nextRow = row + direction
    const nextCol = col + colOffset

    if (
      isInsideBoard(nextRow, nextCol) &&
      board[nextRow][nextCol] === null
    ) {
      moves.push({
        row: nextRow,
        col: nextCol,
      })
    }
  }

  return moves
}

export const applySimpleMove = (board, from, to) => {
  const moves = getSimpleMoves(board, from.row, from.col)

  const isAllowed = moves.some(
    (move) => move.row === to.row && move.col === to.col,
  )

  if (!isAllowed) return null

  // Copia as linhas para preservar o tabuleiro anterior.
  const nextBoard = board.map((row) => [...row])

  // Coloca a peça no destino e limpa a origem.
  nextBoard[to.row][to.col] = nextBoard[from.row][from.col]
  nextBoard[from.row][from.col] = null

  return nextBoard
}

export const getPawnCaptureSteps = (board, row, col) => {
  if (!isInsideBoard(row, col)) return []

  const piece = board[row][col]

  if (!piece || piece.king) return []

  const direction = piece.color === 'white' ? -1 : 1
  const captures = []

  for (const colOffset of [-1, 1]) {
    // Casa que pode conter a peça adversária.
    const middleRow = row + direction
    const middleCol = col + colOffset

    // Casa onde o peão vai aterrar.
    const nextRow = row + direction * 2
    const nextCol = col + colOffset * 2

    if (!isInsideBoard(nextRow, nextCol)) continue

    const middlePiece = board[middleRow][middleCol]

    if (
      middlePiece &&
      middlePiece.color !== piece.color &&
      board[nextRow][nextCol] === null
    ) {
      captures.push({
        to: { row: nextRow, col: nextCol },
        captured: { row: middleRow, col: middleCol },
      })
    }
  }

  return captures
}

export const getCaptureSequences = (board, row, col) => {
  if (!isInsideBoard(row, col)) return []

  const piece = board[row][col]

  if (!piece) return []

  const sequences = []
  const from = { row, col }

  const explore = (currentBoard, position, path, captured) => {
    const steps = piece.king
      ? getKingCaptureSteps(
          currentBoard,
          position.row,
          position.col,
          captured,
        )
      : getPawnCaptureSteps(
          currentBoard,
          position.row,
          position.col,
        )

    if (steps.length === 0) {
      if (captured.length > 0) {
        sequences.push({
          from,
          to: position,
          path,
          captured,
        })
      }

      return
    }

    for (const step of steps) {
      const nextBoard = currentBoard.map((line) => [...line])
      const movingPiece = nextBoard[position.row][position.col]

      nextBoard[position.row][position.col] = null
      nextBoard[step.to.row][step.to.col] = movingPiece

      explore(
        nextBoard,
        step.to,
        [...path, step.to],
        [...captured, step.captured],
      )
    }
  }

  explore(board, from, [from], [])

  return sequences
}

export const getRequiredCaptures = (board, color) => {
  const captures = []

  for (let row = 0; row < 8; row++) {
    for (let col = 0; col < 8; col++) {
      const piece = board[row][col]

      if (!piece || piece.color !== color) continue

      captures.push(...getCaptureSequences(board, row, col))
    }
  }

  if (captures.length === 0) return []

  const maxPieces = Math.max(
    ...captures.map((move) => move.captured.length),
  )

  const longest = captures.filter(
    (move) => move.captured.length === maxPieces,
  )

  const countKings = (move) => {
    return move.captured.filter(
      ({ row, col }) => board[row][col].king,
    ).length
  }

  const maxKings = Math.max(...longest.map(countKings))

  return longest.filter((move) => countKings(move) === maxKings)
}

export const getLegalMoves = (board, color) => {
  const captures = getRequiredCaptures(board, color)

  if (captures.length > 0) return captures

  const moves = []

  for (let row = 0; row < 8; row++) {
    for (let col = 0; col < 8; col++) {
      const piece = board[row][col]

      if (!piece || piece.color !== color) continue

      const from = { row, col }

      const destinations = piece.king
        ? getKingSimpleMoves(board, row, col)
        : getPawnSimpleMoves(board, row, col)

      for (const to of destinations) {
        moves.push({
          from,
          to,
          path: [from, to],
          captured: [],
        })
      }
    }
  }

  return moves
}

export const applyMove = (board, color, path) => {
  if (!Array.isArray(path) || path.length < 2) return null

  // Procura uma jogada permitida com exatamente este percurso.
  const move = getLegalMoves(board, color).find((candidate) =>
    candidate.path.length === path.length &&
    candidate.path.every((square, index) =>
      square.row === path[index]?.row &&
      square.col === path[index]?.col,
    ),
  )

  if (!move) return null

  const nextBoard = board.map((row) => [...row])
  const piece = nextBoard[move.from.row][move.from.col]

  nextBoard[move.from.row][move.from.col] = null

  for (const captured of move.captured) {
    nextBoard[captured.row][captured.col] = null
  }

  const promotionRow = piece.color === 'white' ? 0 : 7

  nextBoard[move.to.row][move.to.col] = {
    ...piece,
    king: piece.king || move.to.row === promotionRow,
  }

  return nextBoard
}

export const getPawnSimpleMoves = (board, row, col) => {
  if (!isInsideBoard(row, col)) return []

  const piece = board[row][col]

  if (!piece || piece.king) return []

  const direction = piece.color === 'white' ? -1 : 1
  const moves = []

  for (const colOffset of [-1, 1]) {
    const nextRow = row + direction
    const nextCol = col + colOffset

    if (
      isInsideBoard(nextRow, nextCol) &&
      board[nextRow][nextCol] === null
    ) {
      moves.push({
        row: nextRow,
        col: nextCol,
      })
    }
  }

  return moves
}

export const getKingSimpleMoves = (board, row, col) => {
  if (!isInsideBoard(row, col)) return []

  const piece = board[row][col]

  if (!piece || !piece.king) return []

  const moves = []

  for (const rowDirection of [-1, 1]) {
    for (const colDirection of [-1, 1]) {
      let nextRow = row + rowDirection
      let nextCol = col + colDirection

      while (isInsideBoard(nextRow, nextCol)) {
        // Qualquer peça bloqueia um movimento sem captura.
        if (board[nextRow][nextCol] !== null) break

        moves.push({
          row: nextRow,
          col: nextCol,
        })

        nextRow += rowDirection
        nextCol += colDirection
      }
    }
  }

  return moves
}

export const getKingCaptureSteps = (board, row, col, captured = []) => {
  if (!isInsideBoard(row, col)) return []

  const piece = board[row][col]

  if (!piece || !piece.king) return []

  const captures = []

  for (const rowDirection of [-1, 1]) {
    for (const colDirection of [-1, 1]) {
      let nextRow = row + rowDirection
      let nextCol = col + colDirection
      let enemy = null

      while (isInsideBoard(nextRow, nextCol)) {
        const target = board[nextRow][nextCol]

        if (target) {
          // Uma peça nossa ou uma segunda peça bloqueia a diagonal.
          if (enemy || target.color === piece.color) break

          const alreadyCaptured = captured.some(
            (square) =>
              square.row === nextRow &&
              square.col === nextCol,
          )

          if (alreadyCaptured) break

          enemy = {
            row: nextRow,
            col: nextCol,
          }
        } else if (enemy) {
          // Cada casa livre depois do adversário é um destino possível.
          captures.push({
            to: { row: nextRow, col: nextCol },
            captured: enemy,
          })
        }

        nextRow += rowDirection
        nextCol += colDirection
      }
    }
  }

  return captures
}

export const getPositionKey = (board, turn) => {
  const cells = board.flat().map((piece) => {
    if (!piece) return '.'

    const symbol = piece.color === 'white' ? 'w' : 'b'

    return piece.king ? symbol.toUpperCase() : symbol
  }).join('')

  return `${turn}:${cells}`
}

export const getMaterial = (board) => {
  const material = {
    white: { pawns: 0, kings: 0 },
    black: { pawns: 0, kings: 0 },
  }

  for (const piece of board.flat()) {
    if (!piece) continue

    const type = piece.king ? 'kings' : 'pawns'
    material[piece.color][type] += 1
  }

  return material
}

export const isTwentyMoveEndgame = (board) => {
  const { white, black } = getMaterial(board)

  // Este final fica reservado para a regra da forçada.
  const isForca =
    white.pawns === 0 &&
    black.pawns === 0 &&
    (
      (white.kings === 3 && black.kings === 1) ||
      (white.kings === 1 && black.kings === 3)
    )

  return (
    !isForca &&
    white.kings >= 1 &&
    black.kings >= 1 &&
    white.pawns + white.kings <= 4 &&
    black.pawns + black.kings <= 4
  )
}

export const updateTwentyMoveCounts = (
  previousBoard,
  nextBoard,
  turn,
  counts,
) => {
  const reset = { white: 0, black: 0 }

  if (
    !isTwentyMoveEndgame(previousBoard) ||
    !isTwentyMoveEndgame(nextBoard)
  ) {
    return reset
  }

  const previousTotal = previousBoard.flat().filter(Boolean).length
  const nextTotal = nextBoard.flat().filter(Boolean).length
  const hadCapture = nextTotal < previousTotal

  const movedPawn = previousBoard.some((row, rowIndex) =>
    row.some((piece, colIndex) =>
      piece &&
      piece.color === turn &&
      !piece.king &&
      nextBoard[rowIndex][colIndex] === null,
    ),
  )

  if (hadCapture || movedPawn) return reset

  return {
    ...counts,
    [turn]: counts[turn] + 1,
  }
}

export const getForcaSide = (board) => {
  const { white, black } = getMaterial(board)

  if (white.pawns > 0 || black.pawns > 0) return null

  if (white.kings === 3 && black.kings === 1) return 'white'
  if (black.kings === 3 && white.kings === 1) return 'black'

  return null
}

export const hasKingOnRiver = (board, color) => {
  return board.some((row, index) => {
    const piece = row[index]

    return piece?.color === color && piece.king
  })
}

export const createForcaState = (board) => {
  const side = getForcaSide(board)

  return {
    side,
    active: side !== null && hasKingOnRiver(board, side),
    moves: 0,
  }
}

export const updateForcaState = (nextBoard, turn, state) => {
  const side = getForcaSide(nextBoard)

  // O material deixou de ser três damas contra uma.
  if (side === null) {
    return { side: null, active: false, moves: 0 }
  }

  // Acabámos de entrar neste final.
  if (state.side !== side) {
    return createForcaState(nextBoard)
  }

  // A jogada que ocupa o Rio inicia a contagem em zero.
  if (!state.active) {
    return {
      side,
      active: hasKingOnRiver(nextBoard, side),
      moves: 0,
    }
  }

  return {
    ...state,
    moves: state.moves + (turn === side ? 1 : 0),
  }
}