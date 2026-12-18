<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'

const props = defineProps({
  gameId: { type: [Number, String], required: true },
})

const MAX_LENGTH = 300

const authStore = useAuthStore()
const socketStore = useSocketStore()

const channel = ref('spectators')
const messages = ref([])
const draft = ref('')
const loading = ref(true)
const sending = ref(false)
const error = ref(null)
const listElement = ref(null)

const canWrite = computed(
  () => authStore.isLoggedIn && !socketStore.isGuest && socketStore.isOnline,
)

const messagesForChannel = computed(() => messages.value)

const title = computed(() =>
  channel.value === 'players' ? 'Chat da partida' : 'Chat dos espetadores',
)

const subtitle = computed(() =>
  channel.value === 'players'
    ? 'Sala privada dos dois jogadores.'
    : 'Conversa aberta a quem está a assistir.',
)

const canSend = computed(
  () => canWrite.value && draft.value.trim().length > 0 && draft.value.trim().length <= MAX_LENGTH,
)

const formatTime = (value) => {
  if (!value) return ''

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return ''

  return new Intl.DateTimeFormat('pt-PT', {
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

const scrollToBottom = () => {
  nextTick(() => {
    const element = listElement.value

    if (element) element.scrollTop = element.scrollHeight
  })
}

const appendMessage = (message) => {
  if (!message || Number(message.gameId) !== Number(props.gameId)) return
  if (message.channel !== channel.value) return

  if (messages.value.some((entry) => entry.id === message.id)) return

  messages.value = [...messages.value, message].slice(-100)
  scrollToBottom()
}

const loadChat = () => {
  if (!socketStore.isOnline) {
    loading.value = false
    return
  }

  const requestedGame = Number(props.gameId)

  loading.value = true
  error.value = null

  socketStore.socket.timeout(5000).emit('get-chat', { gameId: requestedGame }, (timeoutError, ack) => {
    if (Number(props.gameId) !== requestedGame) return

    loading.value = false

    if (timeoutError) {
      error.value = 'Não foi possível carregar o chat.'

      return
    }

    if (!ack?.ok) {
      error.value = ack?.message ?? 'Não foi possível carregar o chat.'

      return
    }

    channel.value = ack.channel === 'players' ? 'players' : 'spectators'
    messages.value = Array.isArray(ack.messages) ? ack.messages.slice(-100) : []
    scrollToBottom()
  })
}

const send = async () => {
  const text = draft.value.trim()

  if (!text || sending.value || !canWrite.value) return

  if (text.length > MAX_LENGTH) {
    error.value = 'A mensagem é demasiado longa.'

    return
  }

  sending.value = true
  error.value = null

  try {
    const ack = await new Promise((resolve) => {
      socketStore.socket
        .timeout(5000)
        .emit('chat-message', { gameId: Number(props.gameId), message: text }, (timeoutError, response) => {
          if (timeoutError) {
            resolve({ ok: false, message: 'O envio demorou demasiado. Tenta novamente.' })
            return
          }

          resolve(response ?? { ok: false, message: 'Não foi possível enviar a mensagem.' })
        })
    })

    if (!ack?.ok) {
      error.value = ack?.message ?? 'Não foi possível enviar a mensagem.'

      return
    }

    draft.value = ''
    appendMessage(ack.message)
  } finally {
    sending.value = false
  }
}

const onChatMessage = (message) => appendMessage(message)

onMounted(() => {
  socketStore.init()
  socketStore.socket.on('chat-message', onChatMessage)
})

onUnmounted(() => {
  socketStore.socket.off('chat-message', onChatMessage)
})

watch(
  () => [Number(props.gameId), socketStore.isOnline],
  ([gameId], previous) => {
    if (previous && previous[0] !== gameId) {
      messages.value = []
      channel.value = 'spectators'
      draft.value = ''
    }

    loadChat()
  },
  { immediate: true },
)
</script>

<template>
  <section class="rounded-xl border bg-card p-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 class="text-base font-bold">{{ title }}</h2>
      <span
        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
        :class="
          channel === 'players'
            ? 'bg-secondary text-primary'
            : 'bg-muted text-muted-foreground'
        "
      >
        {{ channel === 'players' ? 'Privado' : 'Público' }}
      </span>
    </div>
    <p class="mt-1 text-xs text-muted-foreground">{{ subtitle }}</p>

    <div
      ref="listElement"
      class="mt-3 max-h-64 min-h-24 space-y-2 overflow-y-auto rounded-lg border bg-background/60 p-3 text-sm"
      aria-live="polite"
    >
      <p v-if="loading" class="text-xs text-muted-foreground">A carregar mensagens…</p>
      <p
        v-else-if="messagesForChannel.length === 0"
        class="text-xs text-muted-foreground"
      >
        Ainda não há mensagens.
      </p>
      <div
        v-for="entry in messagesForChannel"
        :key="entry.id"
        class="rounded-lg px-2.5 py-1.5"
        :class="
          String(entry.user?.id ?? '') === String(socketStore.identity?.id ?? '')
            ? 'bg-secondary/70'
            : 'bg-card'
        "
      >
        <div class="flex items-baseline justify-between gap-2 text-[11px] text-muted-foreground">
          <span class="truncate font-semibold text-foreground">
            {{ entry.user?.name ?? 'Jogador' }}
            <span v-if="entry.user?.guest" class="font-normal">(convidado)</span>
          </span>
          <time :datetime="entry.sentAt">{{ formatTime(entry.sentAt) }}</time>
        </div>
        <p class="mt-0.5 break-words whitespace-pre-wrap">{{ entry.message }}</p>
      </div>
    </div>

    <p v-if="error" role="alert" class="mt-2 text-xs font-semibold text-red-700">
      {{ error }}
    </p>

    <form
      v-if="authStore.isLoggedIn && !socketStore.isGuest"
      class="mt-3 flex gap-2"
      @submit.prevent="send"
    >
      <label class="min-w-0 flex-1">
        <span class="sr-only">Mensagem para o chat</span>
        <input
          v-model="draft"
          type="text"
          :maxlength="MAX_LENGTH"
          :disabled="!socketStore.isOnline || sending"
          placeholder="Escreve uma mensagem…"
          class="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
          autocomplete="off"
        />
      </label>
      <Button type="submit" size="sm" :disabled="!canSend || sending">Enviar</Button>
    </form>

    <p
      v-else
      class="mt-3 rounded-lg border border-dashed px-3 py-2 text-xs text-muted-foreground"
    >
      <Button as-child size="xs" variant="outline" class="mr-1.5 border-foreground/25 align-middle">
        <RouterLink to="/login">Entra na tua conta</RouterLink>
      </Button>
      para enviar mensagens. Podes continuar a ler o chat.
    </p>

    <p v-if="!socketStore.isOnline" class="mt-2 text-[11px] text-muted-foreground">
      A ligar ao servidor de jogo…
    </p>
  </section>
</template>
