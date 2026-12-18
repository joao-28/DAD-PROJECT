<script setup>
import { computed, inject, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import MatchLayout from '@/components/game/MatchLayout.vue'
import PlayerBar from '@/components/game/PlayerBar.vue'
import InfoCard from '@/components/home/InfoCard.vue'
import { formatMove } from '@/lib/moveHistory'
import { buildReplay } from '@/lib/replay'
import { fetchSavedGame, getReplayMoves } from '@/lib/matchHistory'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'


const apiBaseURL = inject('apiBaseURL', '/api')
const route = useRoute()
const authStore = useAuthStore()

const game = ref(null)
const loading = ref(true)
const error = ref(null)
const step = ref(0)
const replay = ref(null)
let requestVersion = 0
let controller = null

const playerColor = computed(() =>
  String(game.value?.black_player?.id) === String(authStore.currentUser?.id)
    ? 'black'
    : 'white',
)

const load = async () => {
  const version = ++requestVersion
  controller?.abort()
  game.value = null
  replay.value = null
  step.value = 0
  error.value = null
  loading.value = false

  if (!authStore.isLoggedIn) {
    error.value = 'Inicia sessão para rever esta partida.'
    return
  }

  const request = new AbortController()
  controller = request
  loading.value = true

  try {
    const saved = await fetchSavedGame(apiBaseURL, route.params.id, request.signal)
    if (version !== requestVersion) return

    const reconstructed = buildReplay(getReplayMoves(saved))
    game.value = saved
    replay.value = reconstructed
  } catch (failure) {
    if (version !== requestVersion || request.signal.aborted) return

    const status = failure.response?.status

    error.value =
      status === 401
        ? 'Inicia sessão para rever esta partida.'
        : status === 403
          ? 'Não tens acesso a esta partida.'
          : status === 404
            ? 'Partida não encontrada.'
            : failure.isAxiosError || failure.response
              ? 'Não foi possível carregar esta partida.'
              : failure.message || 'Não foi possível carregar esta partida.'
  } finally {
    if (version === requestVersion) loading.value = false
  }
}

const frames = computed(() => {
  if (!replay.value) return []

  return replay.value.positions.map((board, index) => ({
    board,
    move: replay.value.history[index - 1] ?? null,
    color: replay.value.history[index - 1]?.color ?? null,
    history: replay.value.history.slice(0, index),
  }))
})

const current = computed(() => frames.value[step.value] ?? frames.value[0] ?? null)
const total = computed(() => Math.max(frames.value.length - 1, 0))
const movesList = computed(() => frames.value.slice(1))

const replayTurn = computed(() => {
  const color = current.value?.color

  if (!color) return 'white'

  return color === 'white' ? 'black' : 'white'
})

const replayState = computed(() => {
  const frame = current.value

  if (!game.value || !frame) return null

  const result = game.value.result

  return {
    id: `replay-${game.value.id ?? route.params.id}`,
    board: frame.board,
    turn: replayTurn.value,
    status: 'finished',
    winner: result === 'white' || result === 'black' ? result : null,
    result: result ?? null,
    resultReason: game.value.result_reason ?? null,
    history: frame.history,
    moves: step.value,
    lastMove: frame.move,
  }
})

const moveRows = computed(() =>
  Array.from(
    { length: Math.ceil(movesList.value.length / 2) },
    (_, index) => ({
      number: index + 1,
      white: movesList.value[index * 2]?.move ?? null,
      black: movesList.value[index * 2 + 1]?.move ?? null,
    }),
  ),
)

const goTo = (position) => {
  const value = Number(position)

  if (!Number.isFinite(value)) return

  step.value = Math.max(0, Math.min(total.value, Math.trunc(value)))
}

const previous = () => goTo(step.value - 1)
const next = () => goTo(step.value + 1)

const currentLabel = computed(() => {
  if (!current.value?.move) return 'Posição inicial'

  const color = current.value.color === 'white' ? 'Brancas' : 'Pretas'

  return `Lance ${step.value}/${total.value} · ${color}: ${formatMove(current.value.move)}`
})

const outcome = computed(() => {
  if (!game.value?.result) return 'Sem resultado'

  if (game.value.result === 'draw') return 'Empate'
  if (game.value.result === 'white') return 'Vitória das brancas'

  return 'Vitória das pretas'
})

const reasonLabel = (reason) => {
  const labels = {
    capture_all: 'todas as peças capturadas',
    blocked: 'sem jogadas legais',
    resign: 'desistência',
    timeout: 'tempo esgotado',
    agreement: 'acordo mútuo',
    abandonment: 'abandono',
    forca: 'regra da forçada',
    threefold_repetition: 'repetição de posição',
    twenty_moves: 'regra dos 20 lances',
  }

  return labels[reason] ?? reason ?? ''
}

const whiteName = computed(() => game.value?.white_player?.name ?? 'Brancas')
const blackName = computed(() => game.value?.black_player?.name ?? 'Pretas')

const playerRating = (player) => {
  if (!player) return null

  const format = game.value?.time_control
  const rating = format ? player.ratings?.[format]?.rating : null

  return rating ?? player.rating ?? null
}

const whiteRating = computed(() => playerRating(game.value?.white_player))
const blackRating = computed(() => playerRating(game.value?.black_player))

const infoRows = computed(() => {
  if (!game.value) return []

  const rows = [
    { label: 'Resultado', value: outcome.value, bold: true },
  ]

  if (game.value.result_reason) {
    rows.push({ label: 'Motivo', value: reasonLabel(game.value.result_reason) })
  }

  rows.push({ label: 'Tempo', value: timeControlLabel(game.value.time_control) })
  rows.push({ label: 'Lances', value: String(total.value) })

  if (typeof game.value.rating_delta === 'number') {
    const delta = game.value.rating_delta

    rows.push({
      label: 'Variação de rating',
      value: `${delta > 0 ? '+' : ''}${delta}`,
    })
  }

  return rows
})

watch(
  [
    () => route.params.id,
    () => authStore.currentUser?.id,
    () => authStore.isLoggedIn,
  ],
  load,
  { immediate: true },
)

onUnmounted(() => {
  requestVersion++
  controller?.abort()
})
</script>

<template>
  <div v-if="loading" class="mx-auto max-w-xl px-4 py-16 text-center text-muted-foreground">
    A carregar a partida…
  </div>

  <div v-else-if="error" class="mx-auto max-w-xl px-4 py-16 text-center">
    <p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</p>
    <Button as-child variant="outline" class="mt-5 border-foreground">
      <RouterLink to="/history">Voltar ao histórico</RouterLink>
    </Button>
  </div>

  <template v-else-if="game && replayState">
    <div class="mx-auto max-w-[1440px] px-5 pt-8 sm:px-10">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-3xl font-extrabold">Replay</h1>
          <p class="mt-2 text-muted-foreground">
            {{ whiteName }} vs {{ blackName }} ·
            {{ timeControlLabel(game.time_control) }}
          </p>
        </div>

        <Button as-child variant="outline" class="border-foreground">
          <RouterLink to="/history">Voltar ao histórico</RouterLink>
        </Button>
      </div>
    </div>

    <MatchLayout
      title="Partida"
      :details="`${game.is_rated ? 'Ranked' : 'Casual'} · ${outcome}`"
    >
      <template #board>
        <PlayerBar
          :name="playerColor === 'white' ? blackName : whiteName"
          :rating="playerColor === 'white' ? blackRating : whiteRating"
          :color="playerColor === 'white' ? 'black' : 'white'"
          :photo=" (playerColor === 'white'? game.black_player?.photo_url: game.white_player?.photo_url) ?? null"
        />

        <div class="mx-auto mb-1 mt-2 flex max-w-[560px] justify-center">
          <div
            role="status"
            aria-live="polite"
            class="inline-flex max-w-full items-center gap-2 rounded-full border border-border bg-card px-5 py-2 text-sm font-bold text-muted-foreground shadow-sm"
          >
            <span class="truncate">{{ currentLabel }}</span>
          </div>
        </div>

        <Board
          :player-color="playerColor"
          :network-state="replayState"
          read-only
          :show-status="false"
          class="!my-1"
        />

        <PlayerBar
          :name="playerColor === 'white' ? whiteName : blackName"
          :rating="playerColor === 'white' ? whiteRating : blackRating"
          :color="playerColor"
          :photo="(playerColor === 'white' ? game.white_player?.photo_url : game.black_player?.photo_url) ?? null"
        />

        <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
          <Button
            type="button"
            variant="outline"
            :disabled="step === 0"
            @click="goTo(0)"
          >
            Início
          </Button>
          <Button
            type="button"
            variant="outline"
            :disabled="step === 0"
            @click="previous"
          >
            Anterior
          </Button>
          <Button
            type="button"
            variant="outline"
            :disabled="step >= total"
            @click="next"
          >
            Seguinte
          </Button>
          <Button
            type="button"
            variant="outline"
            :disabled="step >= total"
            @click="goTo(total)"
          >
            Fim
          </Button>
          <span class="px-2 text-sm tabular-nums text-muted-foreground">
            Lance {{ step }} / {{ total }}
          </span>
        </div>
      </template>

      <template #notice>
        <div
          v-if="game.result"
          role="status"
          class="rounded-xl border border-[#A9C98A] bg-[#F0F8E8] px-4 py-3.5 text-sm font-semibold text-[#2F4A22]"
        >
          {{ outcome }}{{ game.result_reason ? ` (${reasonLabel(game.result_reason)})` : '' }}.
        </div>
      </template>

      <section class="rounded-xl border bg-card p-5">
        <h2 class="mb-2 text-base font-bold">Jogadas</h2>

        <p v-if="movesList.length === 0" class="text-sm text-muted-foreground">
          Esta partida não tem lances registados.
        </p>

        <div v-else class="history-scroll">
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

                <td :class="{ 'current-move': row.white && step === row.white.number }">
                  <button
                    v-if="row.white"
                    type="button"
                    class="move-button"
                    :aria-current="step === row.white.number ? 'step' : undefined"
                    @click="goTo(row.white.number)"
                  >
                    {{ formatMove(row.white) }}
                  </button>
                  <span v-else>—</span>
                </td>

                <td :class="{ 'current-move': row.black && step === row.black.number }">
                  <button
                    v-if="row.black"
                    type="button"
                    class="move-button"
                    :aria-current="step === row.black.number ? 'step' : undefined"
                    @click="goTo(row.black.number)"
                  >
                    {{ formatMove(row.black) }}
                  </button>
                  <span v-else>—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <InfoCard title="Detalhes" :rows="infoRows" />
    </MatchLayout>
  </template>
</template>

<style scoped>
.history-scroll {
  max-height: 320px;
  overflow: auto;
}

table {
  width: 100%;
  border-collapse: collapse;
  font-variant-numeric: tabular-nums;
}

th,
td {
  padding: 4px;
  border-bottom: 1px solid #e5e7eb;
  text-align: center;
}

.move-button {
  width: 100%;
  cursor: pointer;
  border-radius: 6px;
  padding: 3px 4px;
  font: inherit;
  color: inherit;
}

.move-button:hover {
  background: #f3f4f6;
}

.move-button:focus-visible {
  outline: 2px solid #4f7a35;
  outline-offset: 1px;
}

.current-move {
  background: #fef3c7;
  font-weight: 600;
}
</style>
