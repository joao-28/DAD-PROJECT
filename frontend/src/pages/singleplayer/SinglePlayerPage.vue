<script setup>
import { computed, ref } from 'vue'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'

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

const presets = [
  { id: 'blitz', label: 'Blitz', time: '5+0', minutes: 5, increment: 0 },
  { id: 'rapid', label: 'Rapid', time: '10+5', minutes: 10, increment: 5 },
  { id: 'classical', label: 'Classical', time: '30+0', minutes: 30, increment: 0 },
]

const mode = ref('bot')
const playerColor = ref(null)
const difficulty = ref('medium')
const timeMode = ref('none')
const preset = ref('blitz')
const customMinutes = ref(10)
const customIncrement = ref(0)
const gameStarted = ref(false)

const selectedPreset = computed(() =>
  presets.find((item) => item.id === preset.value),
)

const selectedDifficulty = computed(() =>
  difficulties.find((item) => item.id === difficulty.value),
)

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
  if (!playerColor.value) return false

  if (timeMode.value === 'preset' && preset.value === 'custom' && Number(customMinutes.value) <= 0) {
    return false
  }

  return true
})

const startGame = () => {
  if (!canStart.value) return

  gameStarted.value = true
}

const backToSetup = () => {
  gameStarted.value = false
}
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <section v-if="!gameStarted" class="text-center">
      <h1 class="text-3xl font-extrabold">Treino</h1>

      <p class="mt-3 text-muted-foreground">
        Escolhe o modo, a cor das peças, a dificuldade e o tempo.
      </p>

      <div class="mt-8 grid gap-4 text-left sm:grid-cols-2">
        <button
          v-for="item in modes"
          :key="item.id"
          type="button"
          class="rounded-xl border-2 p-5 transition-colors"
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

      <div class="mt-8 text-left">
        <h2 class="text-lg font-bold">
          {{ mode === 'local' ? 'Cor em baixo' : 'As tuas peças' }}
        </h2>

        <div class="mt-3 flex flex-wrap gap-4">
          <button
            type="button"
            class="w-40 rounded-xl border-2 p-5 text-center transition-colors"
            :class="
              playerColor === 'white'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="playerColor === 'white'"
            @click="playerColor = 'white'"
          >
            <span
              class="mx-auto mb-3 block h-12 w-12 rounded-full
                     bg-[#F8FCF4] border-2 border-[#B9CFA6] shadow"
              aria-hidden="true"
            ></span>
            Brancas
          </button>

          <button
            type="button"
            class="w-40 rounded-xl border-2 p-5 text-center transition-colors"
            :class="
              playerColor === 'black'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="playerColor === 'black'"
            @click="playerColor = 'black'"
          >
            <span
              class="mx-auto mb-3 block h-12 w-12 rounded-full
                     bg-[#26351F] border-2 border-[#172012] shadow"
              aria-hidden="true"
            ></span>
            Pretas
          </button>
        </div>

        <p class="mt-2 text-sm text-muted-foreground">
          As brancas jogam primeiro.
        </p>
      </div>

      <div v-if="mode === 'bot'" class="mt-8 text-left">
        <h2 class="text-lg font-bold">Dificuldade do bot</h2>

        <div class="mt-3 grid gap-3 sm:grid-cols-3">
          <button
            v-for="item in difficulties"
            :key="item.id"
            type="button"
            class="rounded-xl border-2 p-4 text-left transition-colors"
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

      <div class="mt-8 text-left">
        <h2 class="text-lg font-bold">Tempo</h2>

        <div class="mt-3 flex flex-wrap gap-3">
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

        <div v-if="timeMode === 'preset'" class="mt-4 grid gap-3 sm:grid-cols-3">
          <button
            v-for="item in presets"
            :key="item.id"
            type="button"
            class="rounded-xl border-2 p-4 text-left transition-colors"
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
            class="rounded-xl border-2 p-4 text-left transition-colors"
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
          class="mt-4 flex flex-wrap gap-4"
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

      <Button class="mt-8" size="lg" :disabled="!canStart" @click="startGame">
        Começar treino
      </Button>
    </section>

    <section v-else>
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap gap-2 text-sm">
          <span class="rounded-full border border-border bg-card px-3 py-1">
            {{ mode === 'local' ? '2 Jogadores' : 'Bot' }}
          </span>
          <span class="rounded-full border border-border bg-card px-3 py-1">
            {{ playerColor === 'white' ? 'Brancas' : 'Pretas' }}
          </span>
          <span
            v-if="mode === 'bot'"
            class="rounded-full border border-border bg-card px-3 py-1"
          >
            {{ selectedDifficulty?.label }}
          </span>
          <span class="rounded-full border border-border bg-card px-3 py-1">
            {{ timeSummary }}
          </span>
        </div>

        <Button variant="outline" @click="backToSetup">
          Voltar à escolha
        </Button>
      </div>

      <Board
        :player-color="playerColor"
        :mode="mode"
        :difficulty="difficulty"
        :time-control="timeControl"
      />
    </section>
  </div>
</template>
