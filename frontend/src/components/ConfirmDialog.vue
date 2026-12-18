<script setup>
import { onMounted, onUnmounted } from 'vue'
import { Button } from '@/components/ui/button'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  title: {
    type: String,
    default: 'Desistir desta partida?',
  },
  message: {
    type: String,
    default: 'Se desistires, a partida termina e a vitória fica para o adversário.',
  },
  confirmLabel: {
    type: String,
    default: 'Desistir',
  },
  cancelLabel: {
    type: String,
    default: 'Cancelar',
  },
})

const emit = defineEmits(['confirm', 'cancel'])

const onKeydown = (event) => {
  if (props.open && event.key === 'Escape') {
    emit('cancel')
  }
}

onMounted(() => document.addEventListener('keydown', onKeydown))
onUnmounted(() => document.removeEventListener('keydown', onKeydown))
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4"
    role="dialog"
    aria-modal="true"
    :aria-label="title"
    @click.self="emit('cancel')"
  >
    <div class="w-full max-w-sm rounded-2xl border bg-card p-5 shadow-xl">
      <h2 class="text-lg font-bold">{{ title }}</h2>
      <p class="mt-2 text-sm text-muted-foreground">{{ message }}</p>

      <div class="mt-5 flex justify-end gap-2">
        <Button variant="outline" class="border-foreground" @click="emit('cancel')">
          {{ cancelLabel }}
        </Button>
        <Button class="bg-red-600 text-white hover:bg-red-700" autofocus @click="emit('confirm')">
          {{ confirmLabel }}
        </Button>
      </div>
    </div>
  </div>
</template>
