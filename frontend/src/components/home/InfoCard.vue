<script setup>
defineProps({
  title: { type: String, required: true },
  rows: { type: Array, required: true },
  empty: { type: String, default: 'Sem dados.' },
})
</script>

<template>
  <section class="rounded-xl border bg-card p-5">
    <h2 class="mb-2 text-base font-bold">{{ title }}</h2>
    <p v-if="rows.length === 0" class="border-t py-2.5 text-sm text-muted-foreground">
        {{ empty }}
    </p>
    <div
      v-for="row in rows"
      :key="row.label"
      class="flex justify-between gap-3 border-t py-2.5 text-sm"
    >
      <span :class="{ 'font-bold': row.bold }">{{ row.label }}</span>
      <span :class="row.bold ? 'font-bold' : 'text-muted-foreground'">{{ row.value }}</span>
    </div>
  </section>
</template>