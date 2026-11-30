<script setup>
import { computed, ref } from 'vue'
import { generateBoard } from '@/lib/gameLogic'

const props = defineProps({
  playerColor: {
    type: String,
    default: 'white',
  },
})

const board = ref(generateBoard())

const displayOrder = computed(() => {
  const indexes = [0, 1, 2, 3, 4, 5, 6, 7]

  return props.playerColor === 'black'
    ? indexes.reverse()
    : indexes
})
</script>

<template>
  <div class="board">
    <div
      v-for="rowIndex in displayOrder"
      :key="rowIndex"
      class="board-row"
    >
      <div
        v-for="colIndex in displayOrder"
        :key="colIndex"
        class="cell"
        :class="{
          'dark-square': (rowIndex + colIndex) % 2 === 0,
          'light-square': (rowIndex + colIndex) % 2 !== 0,
        }"
      >
        <div
          v-if="board[rowIndex][colIndex]"
          class="piece"
          :class="board[rowIndex][colIndex].color"
        >
          <span v-if="board[rowIndex][colIndex].king">D</span>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.board {
  width: 100%;
  max-width: 560px;
  margin: 20px auto;
  border: 6px solid #374151;
}

.board-row {
  display: grid;
  grid-template-columns: repeat(8, minmax(0, 1fr));
}

.cell {
  aspect-ratio: 1;
  display: grid;
  place-items: center;
}

.dark-square {
  background: #648572;
}

.light-square {
  background: #e3e9e2;
}

.piece {
  width: 72%;
  height: 72%;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-weight: bold;
  box-shadow: 0 3px 4px rgb(0 0 0 / 30%);
}

.white {
  background: #f9fafb;
  border: 3px solid #cbd5e1;
  color: #111827;
}

.black {
  background: #1f2937;
  border: 3px solid #111827;
  color: white;
}
</style>