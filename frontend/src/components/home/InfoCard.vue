<script setup>
defineProps({
  title: { type: String, required: true },
  rows: { type: Array, required: true },
})
</script>

<template>
  <section class="rounded-xl border bg-white p-5">
    <h2 class="mb-2 text-base font-bold">{{ title }}</h2>
    <div
      v-for="row in rows"
      :key="row.label"
      class="flex justify-between gap-3 border-t py-2.5 text-sm"
    >
      <span>{{ row.label }}</span>
      <span class="text-muted-foreground">{{ row.value }}</span>
    </div>
  </section>
</template>