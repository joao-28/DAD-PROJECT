<script setup>
import { computed } from 'vue'
import { defaultAvatarFor } from '@/lib/avatars'

const props = defineProps({
  name: { type: String, required: true },
  rating: { type: Number, default: null },
  time: { type: String, default: null },
  photo: { type: String, default: null },
  color: { type: String, default: null },
  guest: { type: Boolean, default: false },
  admin: { type: Boolean, default: false },
  low: { type: Boolean, default: false },
  active: { type: Boolean, default: false },
  showAvatar: { type: Boolean, default: true },
})

const avatar = computed(() =>
  defaultAvatarFor({
    guest: props.guest,
    admin: props.admin,
    photo: props.photo,
  }),
)

const isWhite = computed(() => props.color === 'white')
</script>

<template>
  <div
    class="flex items-center justify-between gap-3 rounded-xl border bg-card px-3 py-2 font-semibold shadow-sm transition-shadow"
    :class="active ? 'border-[#3F6B28] ring-2 ring-[#4F7A35]' : ''"
  >
    <span class="flex min-w-0 items-center gap-2">
      <img
        v-if="showAvatar"
        :src="avatar"
        alt=""
        aria-hidden="true"
        class="size-8 shrink-0 rounded-full border border-[#B9CFA6] object-cover"
        :class="guest ? 'bg-white' : ''"
      />
      <span
        v-if="color"
        class="size-3.5 shrink-0 rounded-[4px] border"
        :class="
          isWhite
            ? 'border-[#B9CFA6] bg-white'
            : 'border-black/60 bg-[#26351F]'
        "
        :title="isWhite ? 'Brancas' : 'Pretas'"
        :aria-label="isWhite ? 'Brancas' : 'Pretas'"
        role="img"
      />
      <span class="truncate">
        {{ name }}
        <span v-if="rating !== null" class="text-muted-foreground">· {{ rating }}</span>
      </span>
    </span>
    <span
      v-if="time"
      class="shrink-0 rounded-lg border px-3 py-1.5 tabular-nums"
      :class="low ? 'border-red-500 bg-red-50 font-bold text-red-700' : 'bg-card'"
    >
      {{ time }}
    </span>
  </div>
</template>
