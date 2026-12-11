<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import axios from 'axios'
import { Button } from '@/components/ui/button'
import { applyMove, generateBoard, getLegalMoves } from '@/lib/gamelogic'
import { timeControlLabel } from '@/stores/game'

const apiBaseURL = inject('apiBaseURL')
const route = useRoute()

const game = ref(null)
const loading = ref(true)
const error = ref(null)
const step = ref(0)

const load = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/games/${route.params.id}`)
    game.value = response.data.data ?? response.data
    step.value = 0
  } catch {
    error.value = 'Não foi possível carregar esta partida.'
  } finally {
    loading.value = false
  }
}

const colorOf = (move, index) => {
  if (move?.player?.id && game.value?.white_player?.id) {
    return String(move.player.id) === String(game.value.white_player.id) ? 'white' : 'black'
  }

  return index % 2 === 0 ? 'white' : 'black'
}

const squareName = (square) => {
  if (!square || typeof square.row !== 'number' || typeof square.col !== 'number') {
    return '—'
  }

  return `${String.fromCharCode(97 + square.col)}${8 - square.row}`
}

const parseSquare = (value) => {
  const match = /^([a-h])([1-8])$/i.exec(String(value ?? ''))

  if (!match) return null

  return {
    row: 8 - Number(match[2]),
    col: match[1].toLowerCase().charCodeAt(0) - 97,
  }
}

// Older games stored only the algebraic from/to squares. Rebuild the full
// legal path so the existing `applyMove` can replay them too.
const resolveMovePath = (board, color, move) => {
  if (
    Array.isArray(move?.path) &&
    move.path.length >= 2 &&
    typeof move.path[0]?.row === 'number'
  ) {
    return move.path
  }

  const from = parseSquare(move?.from)
  const to = parseSquare(move?.to)

  if (!from || !to) return null

  const legal = getLegalMoves(board, color).find(
    (candidate) =>
      candidate.from.row === from.row &&
      candidate.from.col === from.col &&
      candidate.to.row === to.row &&
      candidate.to.col === to.col,
  )

  return legal?.path ?? [from, to]
}

// Replay must never stop because old/seeded games were recorded with less
// strict rules. Apply the recorded squares directly and infer a jumped piece
// from the diagonal when the server did not store the captured squares.
const applyReplayMove = (board, color, path, captured = []) => {
  if (!Array.isArray(path) || path.length < 2) return null

  const next = board.map((row) => [...row])
  const piece = next[path[0].row]?.[path[0].col]

  if (!piece) return null

  let from = path[0]

  for (let index = 1; index < path.length; index += 1) {
    const to = path[index]
    const explicit = Array.isArray(captured) ? captured[index - 1] : null

    if (explicit) {
      next[explicit.row][explicit.col] = null
    } else if (
      Math.abs(to.row - from.row) === Math.abs(to.col - from.col) &&
      Math.abs(to.row - from.row) >= 2
    ) {
      const rowStep = Math.sign(to.row - from.row)
      const colStep = Math.sign(to.col - from.col)
      let row = from.row + rowStep
      let col = from.col + colStep

      while (row !== to.row && col !== to.col) {
        const target = next[row]?.[col]

        if (target && target.color !== piece.color) {
          next[row][col] = null
          break
        }

        row += rowStep
        col += colStep
      }
    }

    next[from.row][from.col] = null
    next[to.row][to.col] = piece
    from = to
  }

  const final = path.at(-1)
  const promotionRow = piece.color === 'white' ? 0 : 7

  if (final.row === promotionRow) {
    next[final.row][final.col] = { ...next[final.row][final.col], king: true }
  }

  return next
}

const frames = computed(() => {
  if (!game.value) return []

  const list = [{ board: generateBoard(), move: null, color: null }]
  let board = generateBoard()

  for (const [index, move] of (game.value.moves ?? []).entries()) {
    const color = colorOf(move, index)
    const path = resolveMovePath(board, color, move)

    if (!path) break

    const next =
      applyMove(board, color, path) ??
      applyReplayMove(board, color, path, move.captured)

    if (!next) break

    board = next
    list.push({ board, move: { ...move, path }, color })
  }

  return list
})

const current = computed(
  () =>
    frames.value[step.value] ??
    frames.value[0] ?? { board: generateBoard(), move: null, color: null },
)
const total = computed(() => Math.max(frames.value.length - 1, 0))

const previous = () => {
  step.value = Math.max(0, step.value - 1)
}

const next = () => {
  step.value = Math.min(total.value, step.value + 1)
}

const outcome = computed(() => {
  if (!game.value?.result) return 'Sem resultado'

  if (game.value.result === 'draw') return 'Empate'
  if (game.value.result === 'white') return 'Vitória das brancas'

  return 'Vitória das pretas'
})

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Replay</h1>
        <p v-if="game" class="mt-2 text-muted-foreground">
          {{ game.white_player?.name ?? 'Brancas' }} vs
          {{ game.black_player?.name ?? 'Pretas' }} ·
          {{ timeControlLabel(game.time_control) }}
        </p>
      </div>

      <Button as-child variant="outline" class="border-foreground">
        <RouterLink to="/history">Voltar ao histórico</RouterLink>
      </Button>
    </div>

    <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

    <p v-else-if="error" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </p>

    <template v-else-if="game">
      <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_280px]">
        <section>
          <div class="grid grid-cols-8 overflow-hidden rounded-xl border-2 border-[#3F6630] shadow-sm">
            <template v-for="(row, rowIndex) in current.board" :key="rowIndex">
              <div
                v-for="(cell, colIndex) in row"
                :key="`${rowIndex}-${colIndex}`"
                class="relative aspect-square"
                :class="(rowIndex + colIndex) % 2 === 0 ? 'bg-[#7A9A5B]' : 'bg-[#F3E7C9]'"
              >
                <span
                  v-if="cell"
                  class="absolute inset-[18%] rounded-full shadow"
                  :class="
                    cell.color === 'white'
                      ? 'border-2 border-[#B9A98A] bg-[#F8F3E6]'
                      : 'border-2 border-black/40 bg-[#2E2A24]'
                  "
                />
                <span
                  v-if="cell?.king"
                  class="absolute inset-0 grid place-items-center text-xl font-bold text-[#D4A017]"
                >
                  ♛
                </span>
              </div>
            </template>
          </div>

          <div class="mt-4 flex flex-wrap items-center gap-3">
            <Button variant="outline" class="border-foreground" :disabled="step === 0" @click="previous">
              Anterior
            </Button>
            <Button variant="outline" class="border-foreground" :disabled="step >= total" @click="next">
              Seguinte
            </Button>
            <span class="text-sm tabular-nums text-muted-foreground">
              Lance {{ step }} / {{ total }}
            </span>
          </div>
        </section>

        <aside class="rounded-xl border bg-card p-4">
          <h2 class="text-lg font-bold">Partida</h2>
          <dl class="mt-3 space-y-2 text-sm">
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">Resultado</dt>
              <dd class="font-semibold">{{ outcome }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">Motivo</dt>
              <dd class="font-semibold">{{ game.result_reason ?? '—' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">Lances</dt>
              <dd class="font-semibold">{{ game.moves?.length ?? 0 }}</dd>
            </div>
          </dl>

          <h3 class="mt-5 text-sm font-bold uppercase tracking-wide text-muted-foreground">Lances</h3>
          <ol class="mt-2 max-h-72 space-y-1 overflow-auto text-sm">
            <li
              v-for="(frame, index) in frames.slice(1)"
              :key="index"
              class="cursor-pointer rounded px-2 py-1 tabular-nums"
              :class="step === index + 1 ? 'bg-secondary font-bold text-primary' : 'hover:bg-secondary/60'"
              @click="step = index + 1"
            >
              {{ index + 1 }}. {{ frame.color === 'white' ? 'Brancas' : 'Pretas' }}
              {{ squareName(frame.move.path[0]) }}–{{ squareName(frame.move.path.at(-1)) }}
            </li>
          </ol>
        </aside>
      </div>
    </template>
  </div>
</template>
