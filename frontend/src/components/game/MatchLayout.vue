<script setup>
defineProps({
  title: { type: String, required: true },
  details: { type: String, default: '' },
})
</script>

<template>
  <div
    class="mx-auto grid max-w-[1040px] grid-cols-1 items-start justify-center gap-8 p-5 sm:p-10 lg:grid-cols-[minmax(0,560px)_minmax(300px,360px)] lg:p-8 xl:p-10"
  >
    <div class="min-w-0">
      <slot name="board" />
    </div>

    <aside class="flex min-w-0 flex-col gap-4">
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
