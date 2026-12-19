<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue'
import { Handshake, Swords, Trophy, X } from '@lucide/vue'
import { Button } from '@/components/ui/button'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  outcome: {
    type: String,
    default: 'win',
  },
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  reason: {
    type: String,
    default: '',
  },
  stats: {
    type: Array,
    default: () => [],
  },
  ratingDelta: {
    type: Number,
    default: null,
  },
  primaryLabel: {
    type: String,
    default: '',
  },
  secondaryLabel: {
    type: String,
    default: '',
  },
  closeable: {
    type: Boolean,
    default: true,
  },
})

const emit = defineEmits(['close', 'primary', 'secondary'])

const icon = computed(() => {
  if (props.outcome === 'draw') return Handshake
  if (props.outcome === 'loss') return Swords

  return Trophy
})

const hasRatingDelta =
  computed(() => typeof props.ratingDelta === 'number' && Number.isFinite(props.ratingDelta))

const ratingText = computed(() => {
  if (!hasRatingDelta.value) return ''

  const value = Math.round(props.ratingDelta)

  return value > 0 ? `+${value}` : String(value)
})

const onKeydown = (event) => {
  if (props.open && event.key === 'Escape' && props.closeable) {
    emit('close')
  }
}

watch(
  () => props.open,
  (open) => {
    if (typeof document === 'undefined') return

    document.body.style.overflow = open ? 'hidden' : ''
  },
)

onMounted(() => document.addEventListener('keydown', onKeydown))

onUnmounted(() => {
  document.removeEventListener('keydown', onKeydown)
  document.body.style.overflow = ''
})
</script>

<template>
  <Transition name="result-dialog">
    <div
      v-if="open"
      class="fixed inset-0 z-[70] grid place-items-center bg-[#0c1508]/65 p-4 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      :aria-label="title"
      @click.self="closeable && emit('close')"
    >
      <div
        class="relative w-full max-w-md overflow-hidden rounded-3xl border border-[#cfdfbe] bg-card shadow-2xl"
      >
        <button
          v-if="closeable"
          type="button"
          class="absolute right-3 top-3 z-10 grid size-9 place-items-center rounded-full bg-white/15 text-white transition-colors hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
          aria-label="Fechar"
          @click="emit('close')"
        >
          <X class="size-4" aria-hidden="true" />
        </button>

        <div class="result-hero px-6 pb-7 pt-8 text-center text-white" :class="`result-hero--${outcome}`">
          <div
            class="mx-auto grid size-16 place-items-center rounded-full bg-white/15 ring-1 ring-white/30"
          >
            <component :is="icon" class="size-8" aria-hidden="true" />
          </div>
          <h2 class="mt-4 text-3xl font-extrabold tracking-tight">
            {{ title }}
          </h2>
          <p v-if="subtitle" class="mt-1 text-sm font-medium text-white/85">
            {{ subtitle }}
          </p>
          <span
            v-if="reason"
            class="mt-3 inline-flex items-center rounded-full bg-white/15 px-3 py-1 text-xs font-semibold text-white"
          >
            {{ reason }}
          </span>
        </div>

        <div class="px-6 py-5">
          <div
            v-if="hasRatingDelta"
            class="mb-4 flex items-center justify-between rounded-2xl border border-border bg-background/60 px-4 py-3"
          >
            <span class="text-sm font-semibold text-muted-foreground">Variação de Elo</span>
            <span
              class="rounded-full px-3 py-1 text-sm font-extrabold tabular-nums"
              :class="
                ratingDelta > 0
                  ? 'bg-emerald-100 text-emerald-800'
                  : ratingDelta < 0
                    ? 'bg-red-100 text-red-700'
                    : 'bg-muted text-muted-foreground'
              "
            >
              {{ ratingText }}
            </span>
          </div>

          <div v-if="stats.length" class="grid grid-cols-2 gap-2">
            <div
              v-for="stat in stats"
              :key="stat.label"
              class="rounded-xl border border-border bg-background/60 px-3 py-2"
            >
              <p class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                {{ stat.label }}
              </p>
              <p class="mt-0.5 truncate text-sm font-bold">{{ stat.value }}</p>
            </div>
          </div>

          <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row">
            <Button
              v-if="secondaryLabel"
              variant="outline"
              class="flex-1 border-foreground hover:border-[#4F7A35] hover:bg-[#4F7A35] hover:text-white"
              @click="emit('secondary')"
            >
              {{ secondaryLabel }}
            </Button>
            <Button
              v-if="primaryLabel"
              class="flex-1 bg-[#4F7A35] text-white hover:bg-[#3F6630]"
              autofocus
              @click="emit('primary')"
            >
              {{ primaryLabel }}
            </Button>
          </div>
        </div>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
.result-hero {
  position: relative;
  background:
    radial-gradient(circle at 50% 0%, rgb(255 255 255 / 20%), transparent 60%),
    linear-gradient(135deg, #4f7a35, #2f4a22);
}

.result-hero--win {
  background:
    radial-gradient(circle at 50% 0%, rgb(255 255 255 / 24%), transparent 60%),
    linear-gradient(135deg, #4f7a35, #243a1a);
}

.result-hero--loss {
  background:
    radial-gradient(circle at 50% 0%, rgb(255 255 255 / 14%), transparent 60%),
    linear-gradient(135deg, #8a2c2c, #3f1717);
}

.result-hero--draw {
  background:
    radial-gradient(circle at 50% 0%, rgb(255 255 255 / 18%), transparent 60%),
    linear-gradient(135deg, #a16a12, #5a3a08);
}

.result-hero--neutral {
  background:
    radial-gradient(circle at 50% 0%, rgb(255 255 255 / 18%), transparent 60%),
    linear-gradient(135deg, #35606e, #18323b);
}

.result-dialog-enter-active,
.result-dialog-leave-active {
  transition: opacity 180ms ease;
}

.result-dialog-enter-active > div,
.result-dialog-leave-active > div {
  transition:
    opacity 180ms ease,
    transform 180ms ease;
}

.result-dialog-enter-from,
.result-dialog-leave-to {
  opacity: 0;
}

.result-dialog-enter-from > div,
.result-dialog-leave-to > div {
  opacity: 0;
  transform: translateY(14px) scale(0.96);
}
</style>
