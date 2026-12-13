<script setup>
defineProps({
  title: { type: String, required: true },
  details: { type: String, default: '' },
})
</script>

<template>
  <div class="mx-auto flex max-w-[1440px] flex-wrap items-start justify-center gap-8 p-5 sm:p-10">
    <div class="min-w-0 flex-[0_1_824px]">
      <slot name="board" />
    </div>

    <aside class="flex max-w-[360px] flex-[1_1_300px] flex-col gap-4">
      <section class="rounded-xl border bg-card p-5">
        <h2 class="mb-2 text-base font-bold">{{ title }}</h2>
        <p v-if="details" class="text-sm text-muted-foreground">
          {{ details }}
        </p>
      </section>

      <slot name="notice" />
      <slot />
    </aside>
  </div>
</template>
