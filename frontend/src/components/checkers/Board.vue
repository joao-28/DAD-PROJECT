<script setup>
import { computed, ref } from 'vue'
import { generateBoard } from '@/lib/gamelogic'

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
  border: 6px solid #26211B;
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
  background: #6B4A1F;
}

.light-square {
  background: #EBCB78;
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
  background: #F6EBD0;
  border: 3px solid #C9B58A;
  color: #111827;
}

.black {
  background: #26211B;
  border: 3px solid #0D0B09;
  color: white;
}
</style>