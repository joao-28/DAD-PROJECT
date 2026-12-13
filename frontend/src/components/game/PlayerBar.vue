<script setup>
import { computed } from 'vue'
import { defaultAvatarFor } from '@/lib/avatars'

const props = defineProps({
  name: { type: String, required: true },
  rating: { type: Number, default: null },
  time: { type: String, default: null },
  photo: { type: String, default: null },
  guest: { type: Boolean, default: false },
  admin: { type: Boolean, default: false },
  showAvatar: { type: Boolean, default: true },
})

const avatar = computed(() =>
  defaultAvatarFor({
    guest: props.guest,
    admin: props.admin,
    photo: props.photo,
  }),
)
</script>

<template>
  <div class="flex items-center justify-between px-1 py-2 font-semibold">
    <span class="flex min-w-0 items-center gap-2">
      <img
        v-if="showAvatar"
        :src="avatar"
        alt=""
        aria-hidden="true"
        class="size-8 shrink-0 rounded-full border border-[#B9CFA6] object-cover"
        :class="guest ? 'bg-white' : ''"
      />
      <span class="truncate">
        {{ name }}
        <span v-if="rating !== null" class="text-muted-foreground">· {{ rating }}</span>
      </span>
    </span>
    <span v-if="time" class="shrink-0 rounded-lg border bg-card px-3 py-1.5 tabular-nums">
      {{ time }}
    </span>
  </div>
</template>
