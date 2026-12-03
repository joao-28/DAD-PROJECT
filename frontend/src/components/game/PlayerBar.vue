<script setup>
defineProps({
  name: { type: String, required: true },
  rating: { type: Number, required: true },
  time: { type: String, required: true },
})
</script>

<template>
  <div class="flex items-center justify-between px-1 py-2 font-semibold">
    <span>{{ name }} · {{ rating }}</span>
    <span class="rounded-lg border bg-white px-3 py-1.5 tabular-nums">
      {{ time }}
    </span>
  </div>
</template>