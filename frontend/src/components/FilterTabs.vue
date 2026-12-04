<script setup>
defineProps({
  options: { type: Array, required: true },
})

const selected = defineModel({ type: String })
</script>

<template>
  <div class="flex flex-wrap gap-2">
    <button
      v-for="option in options"
      :key="option"
      type="button"
      class="min-h-11 cursor-pointer rounded-lg border px-4 text-sm font-semibold"
      :class="option === selected ? 'bg-primary text-primary-foreground' : 'bg-white'"
      @click="selected = option"
    >
      {{ option }}
    </button>
  </div>
</template>