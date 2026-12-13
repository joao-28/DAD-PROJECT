<script setup>
import { computed, ref, watch } from 'vue'
import { formatMove } from '@/lib/moveHistory'

const props = defineProps({
  history: {
    type: Array,
    default: () => [],
  },
})

const historyElement = ref(null)

const activeHistory = computed(() =>
  Array.isArray(props.history) ? props.history : [],
)

const moveRows = computed(() =>
  Array.from(
    { length: Math.ceil(activeHistory.value.length / 2) },
    (_, index) => ({
      number: index + 1,
      white: activeHistory.value[index * 2],
      black: activeHistory.value[index * 2 + 1] ?? null,
    }),
  ),
)

watch(
  () => activeHistory.value.length,
  () => {
    const element = historyElement.value

    if (element) {
      element.scrollTop = element.scrollHeight
    }
  },
  { flush: 'post' },
)
</script>

<template>
  <section class="rounded-xl border bg-card p-5">
    <h2 class="mb-2 text-base font-bold">Jogadas</h2>

    <p v-if="activeHistory.length === 0" class="text-sm text-muted-foreground">
      As jogadas aparecem aqui quando a partida começar.
    </p>

    <div v-else ref="historyElement" class="history-scroll">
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

            <td :class="{ 'latest-move': row.white.number === activeHistory.length }">
              {{ formatMove(row.white) }}
            </td>

            <td :class="{ 'latest-move': row.black?.number === activeHistory.length }">
              {{ row.black ? formatMove(row.black) : '—' }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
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
  padding: 7px 4px;
  border-bottom: 1px solid #e5e7eb;
  text-align: center;
}

.latest-move {
  background: #fef3c7;
  font-weight: 600;
}
</style>
