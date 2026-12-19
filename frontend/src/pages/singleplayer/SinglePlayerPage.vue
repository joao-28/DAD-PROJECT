<script setup>
import { computed, ref, watch } from 'vue'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'
import MatchLayout from '@/components/game/MatchLayout.vue'
import PlayerBar from '@/components/game/PlayerBar.vue'
import GameResultDialog from '@/components/game/GameResultDialog.vue'
import MoveHistory from '@/components/checkers/MoveHistory.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import InfoCard from '@/components/home/InfoCard.vue'
import { useAuthStore } from '@/stores/auth'
import redFlagIcon from '@/assets/red-flag-waving.svg'

const authStore = useAuthStore()

const modes = [
  {
    id: 'local',
    label: '2 Jogadores (local)',
    description: 'Joguem os dois no mesmo dispositivo.',
  },
  {
    id: 'bot',
    label: 'Bot',
    description: 'Joga contra o computador.',
  },
]

const difficulties = [
  { id: 'easy', label: 'Fácil', description: 'Joga ao calhas.' },
  { id: 'medium', label: 'Médio', description: 'Procura capturas e boas trocas.' },
  { id: 'hard', label: 'Difícil', description: 'Pensa alguns lances à frente.' },
]

const colorOptions = [
  { id: 'white', label: 'Brancas' },
  { id: 'black', label: 'Pretas' },
  { id: 'random', label: 'Aleatório' },
]

const presets = [
  { id: 'blitz', label: 'Blitz', time: '5+0', minutes: 5, increment: 0 },
  { id: 'rapid', label: 'Rapid', time: '10+5', minutes: 10, increment: 5 },
  { id: 'classical', label: 'Classical', time: '30+0', minutes: 30, increment: 0 },
]

const mode = ref('bot')
const colorChoice = ref(null)
const playerColor = ref(null)
const difficulty = ref('medium')
const timeMode = ref('none')
const preset = ref('blitz')
const customMinutes = ref(10)
const customIncrement = ref(0)
const gameStarted = ref(false)
const boardRef = ref(null)
const boardKey = ref(0)
const resignOpen = ref(false)
const resultDismissed = ref(false)

const selectedPreset = computed(() =>
  presets.find((item) => item.id === preset.value),
)

const selectedDifficulty = computed(() =>
  difficulties.find((item) => item.id === difficulty.value),
)

const randomColor = computed(() => colorChoice.value === 'random')

const colorLabel = (color) => (color === 'white' ? 'Brancas' : 'Pretas')

const otherColor = (color) => (color === 'white' ? 'black' : 'white')

const bottomColor = computed(() => {
  if (mode.value === 'local') return boardRef.value?.turn ?? 'white'

  return playerColor.value ?? 'white'
})

const topColor = computed(() => otherColor(bottomColor.value))

const matchTitle = computed(() =>
  mode.value === 'local' ? 'Treino · 2 Jogadores' : 'Treino · Bot',
)

const matchDetails = computed(() =>
  mode.value === 'local'
    ? 'Jogam os dois no mesmo dispositivo. Não altera o rating.'
    : 'Jogas contra o computador. Não altera o rating.',
)

const topName = computed(() =>
  mode.value === 'local'
    ? `Jogador · ${colorLabel(topColor.value)}`
    : `Bot · ${selectedDifficulty.value?.label ?? ''}`,
)

const bottomName = computed(() =>
  mode.value === 'local'
    ? `Jogador · ${colorLabel(bottomColor.value)}`
    : `Tu · ${colorLabel(bottomColor.value)}`,
)

const matchRows = computed(() => {
  const rows = [
    {
      label: 'Cor',
      value: `${colorLabel(playerColor.value)}${randomColor.value ? ' (sorteada)' : ''}`,
    },
  ]

  if (mode.value === 'bot') {
    rows.push({
      label: 'Dificuldade',
      value: selectedDifficulty.value?.label ?? '—',
    })
  }

  rows.push({ label: 'Tempo', value: timeSummary.value })

  return rows
})

const timeControl = computed(() => {
  if (timeMode.value === 'none') return null

  if (preset.value === 'custom') {
    const minutes = Number(customMinutes.value) || 0
    const increment = Number(customIncrement.value) || 0

    return {
      minutes,
      increment,
      label: `Personalizado ${minutes}+${increment}`,
    }
  }

  if (!selectedPreset.value) return null

  return {
    minutes: selectedPreset.value.minutes,
    increment: selectedPreset.value.increment,
    label: `${selectedPreset.value.label} ${selectedPreset.value.time}`,
  }
})

const timeSummary = computed(() => {
  if (!timeControl.value) return 'Sem tempo'

  return timeControl.value.label
})

const canStart = computed(() => {
  if (!colorChoice.value) return false

  if (timeMode.value === 'preset' && preset.value === 'custom' && Number(customMinutes.value) <= 0) {
    return false
  }

  return true
})

const startGame = () => {
  if (!canStart.value) return

  playerColor.value =
    colorChoice.value === 'random'
      ? Math.random() < 0.5
        ? 'white'
        : 'black'
      : colorChoice.value

  resultDismissed.value = false
  boardKey.value += 1
  gameStarted.value = true
}

const backToSetup = () => {
  resultDismissed.value = false
  boardKey.value += 1
  gameStarted.value = false
}

const resignGame = () => {
  resignOpen.value = true
}

const confirmResign = () => {
  resignOpen.value = false
  boardRef.value?.resign()
}

const swatchClass = (id) => {
  if (id === 'black') return 'border-2 border-[#172012] bg-[#26351F]'
  if (id === 'random') return 'border-2 border-[#B9CFA6]'

  return 'border-2 border-[#B9CFA6] bg-[#F8FCF4]'
}

const swatchStyle = (id) =>
  id === 'random'
    ? 'background: linear-gradient(90deg, #F8FCF4 0 50%, #26351F 50% 100%);'
    : null

const drawReasonLabels = {
  threefold_repetition: 'Repetição de posição',
  twenty_moves: 'Regra dos 20 lances',
  forca: 'Regra da forçada',
}

const showResult = computed(
  () =>
    gameStarted.value &&
    !resultDismissed.value &&
    Boolean(boardRef.value?.isGameOver),
)

const resultOutcome = computed(() => {
  const board = boardRef.value

  if (!board) return 'win'
  if (board.drawReason) return 'draw'
  if (mode.value === 'local') return 'neutral'

  return board.winner === playerColor.value ? 'win' : 'loss'
})

const resultTitle = computed(() => {
  const board = boardRef.value

  if (!board) return ''
  if (board.drawReason) return 'Empate'

  if (mode.value === 'local') {
    return board.winner === 'white' ? 'Vitória das Brancas' : 'Vitória das Pretas'
  }

  return board.winner === playerColor.value ? 'Vitória' : 'Derrota'
})

const resultSubtitle = computed(() => {
  const board = boardRef.value

  if (!board) return ''
  if (board.drawReason) return 'A partida terminou em igualdade.'

  if (mode.value === 'local') {
    return board.winner === 'white'
      ? 'As brancas venceram a partida.'
      : 'As pretas venceram a partida.'
  }

  return board.winner === playerColor.value
    ? 'Ganhaste ao bot!'
    : 'O bot venceu a partida.'
})

const resultReason = computed(() => {
  const reason = boardRef.value?.drawReason

  return reason ? (drawReasonLabels[reason] ?? reason) : ''
})

const resultStats = computed(() => {
  const stats = [
    { label: 'Jogadas', value: String(boardRef.value?.history?.length ?? 0) },
    { label: 'Tempo', value: timeSummary.value },
  ]

  if (mode.value === 'bot') {
    stats.push({
      label: 'Dificuldade',
      value: selectedDifficulty.value?.label ?? '—',
    })
  } else {
    stats.push({ label: 'Modo', value: '2 jogadores' })
  }

  return stats
})

const closeResult = () => {
  resultDismissed.value = true
}

const rematch = () => {
  resultDismissed.value = false
  boardKey.value += 1
}

const backToSetupFromResult = () => {
  backToSetup()
}

watch(
  () => boardRef.value?.isGameOver,
  (over) => {
    if (over) resultDismissed.value = false
  },
)
</script>

<template>
  <div>
    <section v-if="!gameStarted" class="mx-auto max-w-4xl px-4 py-8 text-center">
      <h1 class="text-3xl font-extrabold">Treino</h1>

      <p class="mt-3 text-muted-foreground">
        Escolhe o modo, a cor das peças, a dificuldade e o tempo.
      </p>

      <div class="mx-auto mt-8 grid max-w-2xl gap-4 sm:grid-cols-2">
        <button
          v-for="item in modes"
          :key="item.id"
          type="button"
          class="rounded-xl border-2 p-5 text-center transition-colors"
          :class="
            mode === item.id
              ? 'border-primary bg-secondary'
              : 'border-border bg-card hover:border-primary/60'
          "
          :aria-pressed="mode === item.id"
          @click="mode = item.id"
        >
          <strong class="block text-base">{{ item.label }}</strong>
          <span class="mt-1 block text-sm text-muted-foreground">
            {{ item.description }}
          </span>
        </button>
      </div>

      <div class="mt-8">
        <h2 class="text-lg font-bold">
          {{ mode === 'local' ? 'Cor em baixo' : 'As tuas peças' }}
        </h2>

        <div class="mt-3 flex flex-wrap justify-center gap-4">
          <button
            v-for="item in colorOptions"
            :key="item.id"
            type="button"
            class="w-40 rounded-xl border-2 p-5 text-center transition-colors"
            :class="
              colorChoice === item.id
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="colorChoice === item.id"
            @click="colorChoice = item.id"
          >
            <span
              class="mx-auto mb-3 block h-12 w-12 rounded-full shadow"
              :class="swatchClass(item.id)"
              :style="swatchStyle(item.id)"
              aria-hidden="true"
            ></span>
            {{ item.label }}
          </button>
        </div>

        <p class="mt-2 text-sm text-muted-foreground">
          As brancas jogam primeiro.
          <span v-if="randomColor">A cor é sorteada quando começas.</span>
        </p>
      </div>

      <div v-if="mode === 'bot'" class="mt-8">
        <h2 class="text-lg font-bold">Dificuldade do bot</h2>

        <div class="mx-auto mt-3 grid max-w-2xl gap-3 sm:grid-cols-3">
          <button
            v-for="item in difficulties"
            :key="item.id"
            type="button"
            class="rounded-xl border-2 p-4 text-center transition-colors"
            :class="
              difficulty === item.id
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="difficulty === item.id"
            @click="difficulty = item.id"
          >
            <strong class="block">{{ item.label }}</strong>
            <span class="mt-1 block text-sm text-muted-foreground">
              {{ item.description }}
            </span>
          </button>
        </div>
      </div>

      <div class="mt-8">
        <h2 class="text-lg font-bold">Tempo</h2>

        <div class="mt-3 flex flex-wrap justify-center gap-3">
          <button
            type="button"
            class="rounded-xl border-2 px-5 py-3 text-sm font-semibold transition-colors"
            :class="
              timeMode === 'none'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="timeMode === 'none'"
            @click="timeMode = 'none'"
          >
            Sem tempo
          </button>
          <button
            type="button"
            class="rounded-xl border-2 px-5 py-3 text-sm font-semibold transition-colors"
            :class="
              timeMode === 'preset'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="timeMode === 'preset'"
            @click="timeMode = 'preset'"
          >
            Com tempo
          </button>
        </div>

        <div
          v-if="timeMode === 'preset'"
          class="mx-auto mt-4 grid max-w-3xl gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
          <button
            v-for="item in presets"
            :key="item.id"
            type="button"
            class="rounded-xl border-2 p-4 text-center transition-colors"
            :class="
              preset === item.id
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="preset === item.id"
            @click="preset = item.id"
          >
            <strong class="block">{{ item.label }}</strong>
            <span class="mt-1 block text-sm tabular-nums text-muted-foreground">
              {{ item.time }}
            </span>
          </button>

          <button
            type="button"
            class="rounded-xl border-2 p-4 text-center transition-colors"
            :class="
              preset === 'custom'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="preset === 'custom'"
            @click="preset = 'custom'"
          >
            <strong class="block">Personalizado</strong>
            <span class="mt-1 block text-sm text-muted-foreground">
              Minutos e incremento.
            </span>
          </button>
        </div>

        <div
          v-if="timeMode === 'preset' && preset === 'custom'"
          class="mt-4 flex flex-wrap justify-center gap-4"
        >
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Minutos
            <input
              v-model.number="customMinutes"
              type="number"
              min="1"
              max="180"
              class="w-32 rounded-md border border-border bg-card px-3 py-2 font-normal"
            />
          </label>

          <label class="flex flex-col gap-1 text-sm font-semibold">
            Incremento (segundos)
            <input
              v-model.number="customIncrement"
              type="number"
              min="0"
              max="120"
              class="w-32 rounded-md border border-border bg-card px-3 py-2 font-normal"
            />
          </label>
        </div>
      </div>

      <div class="mt-8 flex justify-center">
        <Button size="lg" :disabled="!canStart" @click="startGame">
          Começar treino
        </Button>
      </div>
    </section>

    <MatchLayout v-else :title="matchTitle" :details="matchDetails">
      <template #board>
        <PlayerBar
          :name="topName"
          :color="topColor"
          :guest="!authStore.isLoggedIn"
          :admin="authStore.isAdmin"
          :show-avatar="mode !== 'bot'"
          :active="!boardRef?.isGameOver && boardRef?.turn === topColor"
        />
        <Board
          :key="boardKey"
          ref="boardRef"
          :player-color="playerColor"
          :mode="mode"
          :difficulty="difficulty"
          :time-control="timeControl"
          status-box
          class="!my-1"
        />
        <PlayerBar
          :name="bottomName"
          :color="bottomColor"
          :guest="!authStore.isLoggedIn"
          :admin="authStore.isAdmin"
          :photo="authStore.currentUser?.photo_url ?? null"
          :active="!boardRef?.isGameOver && boardRef?.turn === bottomColor"
        />
      </template>

      <MoveHistory :history="boardRef?.history ?? []" />

      <InfoCard title="Configuração" :rows="matchRows" />

      <div class="flex flex-wrap gap-3">
        <Button
          variant="outline"
          class="flex-1 hover:border-[#4F7A35] hover:bg-[#4F7A35] hover:text-white"
          @click="backToSetup"
        >
          Voltar à escolha
        </Button>
        <Button
          v-if="mode === 'bot'"
          variant="outline"
          class="flex-1 border-foreground hover:border-red-700 hover:bg-red-600 hover:text-white hover:[&_img]:brightness-0 hover:[&_img]:invert"
          :disabled="boardRef?.isGameOver"
          @click="resignGame"
        >
          <img :src="redFlagIcon" alt="" aria-hidden="true" class="size-4 transition-[filter]" />
          Desistir
        </Button>
      </div>
    </MatchLayout>

    <ConfirmDialog
      :open="resignOpen"
      @confirm="confirmResign"
      @cancel="resignOpen = false"
    />

    <GameResultDialog
      :open="showResult"
      :outcome="resultOutcome"
      :title="resultTitle"
      :subtitle="resultSubtitle"
      :reason="resultReason"
      :stats="resultStats"
      primary-label="Jogar novamente"
      secondary-label="Voltar à escolha"
      @close="closeResult"
      @primary="rematch"
      @secondary="backToSetupFromResult"
    />
  </div>
</template>
