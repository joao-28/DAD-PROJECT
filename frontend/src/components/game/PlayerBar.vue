<script setup>
defineProps({
  name: { type: String, required: true },
  rating: { type: Number, default: null },
  time: { type: String, default: null },
})
</script>

<template>
  <div class="flex items-center justify-between px-1 py-2 font-semibold">
    <span>
      {{ name }}
      <span v-if="rating !== null" class="text-muted-foreground">· {{ rating }}</span>
    </span>
    <span v-if="time" class="rounded-lg border bg-card px-3 py-1.5 tabular-nums">
      {{ time }}
    </span>
  </div>
</template>
