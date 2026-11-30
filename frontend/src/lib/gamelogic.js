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