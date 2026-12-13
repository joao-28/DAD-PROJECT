<script setup>
import { computed, ref, watch } from 'vue'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import { buildReplay } from '@/lib/replay'
import { formatMove } from '@/lib/moveHistory'

const props = defineProps({
  history: { type: Array, required: true },
  playerColor: { type: String, default: 'white' },
})

const currentPly = ref(0)

const replay = computed(() => {
  try {
    return { ...buildReplay(props.history), error: '' }
  } catch (error) {
    return {
      positions: [],
      history: [],
      error: error.message || 'Não foi possível reconstruir esta partida.',
    }
  }
})

const totalMoves = computed(() => replay.value.history.length)
const selectedMove = computed(() => replay.value.history[currentPly.value - 1] ?? null)

const positionLabel = computed(() => {
  if (!selectedMove.value) return 'Posição inicial'

  const color = selectedMove.value.color === 'white' ? 'Brancas' : 'Pretas'

  return `${color}: ${formatMove(selectedMove.value)}`
})

const replayState = computed(() => ({
  board: replay.value.positions[currentPly.value],
  turn: currentPly.value % 2 === 0 ? 'white' : 'black',
  status: 'playing',
  moves: currentPly.value,
  history: replay.value.history.slice(0, currentPly.value),
}))

const goTo = (position) => {
  const value = Number(position)

  if (!Number.isFinite(value)) return

  currentPly.value = Math.max(0, Math.min(totalMoves.value, Math.trunc(value)))
}

watch(replay, () => { currentPly.value = 0 })
</script>

<template>
  <section aria-label="Rever o jogo">
    <h2 class="text-center text-lg font-bold">Rever o jogo</h2>

    <p v-if="replay.error" role="alert" class="mt-3 rounded-xl border p-4 text-sm text-red-600">
      {{ replay.error }}
    </p>

    <template v-else>
      <div role="group" aria-label="Navegação do replay" class="mt-3 flex flex-wrap justify-center gap-2">
        <Button type="button" variant="outline" :disabled="currentPly === 0" @click="goTo(0)">
          Início
        </Button>
        <Button type="button" variant="outline" :disabled="currentPly === 0" @click="goTo(currentPly - 1)">
          Anterior
        </Button>
        <Button type="button" variant="outline" :disabled="currentPly === totalMoves" @click="goTo(currentPly + 1)">
          Seguinte
        </Button>
        <Button type="button" variant="outline" :disabled="currentPly === totalMoves" @click="goTo(totalMoves)">
          Fim
        </Button>
      </div>

      <p class="mt-3 text-center text-sm" aria-live="polite">
        {{ currentPly }}/{{ totalMoves }} · {{ positionLabel }}
      </p>

      <label class="mx-auto my-3 block max-w-[560px] text-sm">
        <span class="sr-only">Escolher posição do replay</span>
        <input
          type="range"
          min="0"
          :max="totalMoves"
          step="1"
          :value="currentPly"
          :disabled="totalMoves === 0"
          :aria-valuetext="`${currentPly}/${totalMoves} · ${positionLabel}`"
          class="w-full accent-[#4F7A35]"
          @input="goTo($event.target.value)"
        >
      </label>

      <Board
        :player-color="props.playerColor"
        :network-state="replayState"
        mode="local"
        read-only
      />
    </template>
  </section>
</template>
