import axios from 'axios'

const endpoint = (base, path) =>
  `${base.replace(/\/+$/, '')}${path}`

export const fetchMyGames = async (base, page, signal) => {
  const { data } = await axios.get(endpoint(base, '/games'), {
    params: {
      mine: 1,
      status: 'finished',
      page,
    },
    signal,
  })

  if (!Array.isArray(data?.data)) {
    throw new Error('A API devolveu um histórico inválido.')
  }

  return {
    games: data.data,
    lastPage: Number(data.meta?.last_page ?? 1),
  }
}

export const fetchSavedGame = async (base, id, signal) => {
  if (!/^[1-9]\d*$/.test(String(id))) {
    throw new Error('Partida inválida.')
  }

  const { data } = await axios.get(
    endpoint(base, `/games/${id}/history`),
    { signal },
  )

  if (!data?.data?.id) {
    throw new Error('A API devolveu uma partida inválida.')
  }

  return data.data
}

const squareCoordinates = (square) => {
  if (
    typeof square === 'string' &&
    /^[a-h][1-8]$/.test(square)
  ) {
    return {
      row: 8 - Number(square[1]),
      col: square.charCodeAt(0) - 97,
    }
  }

  if (
    Number.isInteger(square?.row) &&
    Number.isInteger(square?.col) &&
    square.row >= 0 &&
    square.row < 8 &&
    square.col >= 0 &&
    square.col < 8
  ) {
    return {
      row: square.row,
      col: square.col,
    }
  }

  throw new Error('O histórico contém uma coordenada inválida.')
}

export const getReplayMoves = (game) => {
  if (!game.history_available || !Array.isArray(game.moves)) {
    throw new Error(
      'Esta partida não tem um histórico completo para rever.',
    )
  }

  if (
    game.moves_count !== undefined &&
    Number(game.moves_count) !== game.moves.length
  ) {
    throw new Error('Faltam movimentos no histórico desta partida.')
  }

  return game.moves.map((move, index) => {
    const color = index % 2 === 0 ? 'white' : 'black'

    if (
      Number(move.number) !== index + 1 ||
      (move.color !== undefined && move.color !== color) ||
      !Array.isArray(move.path) ||
      move.path.length < 2
    ) {
      throw new Error(
        `O histórico está incompleto na jogada ${index + 1}.`,
      )
    }

    return {
      number: index + 1,
      color,
      path: move.path.map(squareCoordinates),
    }
  })
}

export const gameOutcome = (game, userID) => {
  if (game.result === 'draw') return 'Empate'

  let color = null

  if (String(game.white_player?.id) === String(userID)) {
    color = 'white'
  } else if (String(game.black_player?.id) === String(userID)) {
    color = 'black'
  }

  if (!color) {
    return game.result === 'white'
      ? 'Brancas venceram'
      : 'Pretas venceram'
  }

  return game.result === color ? 'Vitória' : 'Derrota'
}

export const formatGameDate = (value) => {
  if (!value) return '—'

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(date)
}