<script setup>
import { ref } from 'vue'
import { Button } from '@/components/ui/button'
import Board from '@/components/checkers/Board.vue'

const playerColor = ref(null)
const gameStarted = ref(false)

const startGame = () => {
  if (!playerColor.value) return

  gameStarted.value = true
}
</script>

<template>
  <div class="max-w-2xl mx-auto px-4 py-8">
    <section v-if="!gameStarted" class="text-center">
      <h1 class="text-3xl font-bold">Singleplayer</h1>

      <p class="mt-3 text-muted-foreground">
        Escolhe a cor das tuas peças.
      </p>

      <div class="flex justify-center gap-5 my-8">
        <button
          type="button"
          class="w-36 p-6 border-2 rounded-xl"
          :class="
            playerColor === 'white'
              ? 'border-primary bg-secondary'
              : 'border-border'
          "
          :aria-pressed="playerColor === 'white'"
          @click="playerColor = 'white'"
        >
          <span
            class="block w-12 h-12 mx-auto mb-3 rounded-full
                   bg-card border-2 border-border shadow"
            aria-hidden="true"
          ></span>

          Brancas
        </button>

        <button
          type="button"
          class="w-36 p-6 border-2 rounded-xl"
          :class="
            playerColor === 'black'
              ? 'border-primary bg-secondary'
              : 'border-border'
          "
          :aria-pressed="playerColor === 'black'"
          @click="playerColor = 'black'"
        >
          <span
            class="block w-12 h-12 mx-auto mb-3 rounded-full
                   bg-[#26351F] border-2 border-[#172012] shadow"
            aria-hidden="true"
          ></span>

          Pretas
        </button>
      </div>

      <p class="mb-5 text-muted-foreground">
        As brancas jogam primeiro.
      </p>

      <Button :disabled="!playerColor" @click="startGame">
        Começar jogo
      </Button>
    </section>

    <section v-else>
      <div class="flex items-center justify-between gap-4">
        <p>
          A tua cor:
          <strong>
            {{ playerColor === 'white' ? 'Brancas' : 'Pretas' }}
          </strong>
        </p>

        <Button variant="outline" @click="gameStarted = false">
          Voltar à escolha
        </Button>
      </div>

      <Board :player-color="playerColor" />
    </section>
  </div>
</template>