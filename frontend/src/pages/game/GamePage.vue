<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'
import { useGameStore } from '@/stores/game'
import { useSocketStore } from '@/stores/socket'

const apiBaseURL = inject('apiBaseURL')
const router = useRouter()
const apiStore = useAPIStore()
const authStore = useAuthStore()
const gameStore = useGameStore()
const socketStore = useSocketStore()

const formats = [
  { id: 'blitz', label: 'Blitz', short: '5+0', description: '5 minutos por jogador.' },
  { id: 'rapid', label: 'Rapid', short: '10+5', description: '10 minutos + 5s por jogada.' },
  { id: 'classical', label: 'Classical', short: '30+0', description: '30 minutos por jogador.' },
]

const format = ref('rapid')
const searching = ref(false)
const settings = ref(null)

const myRating = (id) => authStore.currentUser?.ratings?.[id]?.rating ?? 1000
const isProvisional = (id) => authStore.currentUser?.ratings?.[id]?.is_provisional ?? true

const entryFee = computed(() => Number(settings.value?.ranked_entry_fee ?? 0))
const rakePercent = computed(() => Number(settings.value?.tournament_rake_percent ?? 0))
const prize = computed(() =>
  Math.floor((2 * entryFee.value * (100 - rakePercent.value)) / 100),
)
const balance = computed(() => Number(authStore.currentUser?.wallet?.balance ?? 0))
const hasEnoughBalance = computed(() => balance.value >= entryFee.value)

const canSearch = computed(
  () => authStore.isLoggedIn && socketStore.connected && hasEnoughBalance.value,
)

const loadSettings = async () => {
  try {
    const response = await axios.get(`${apiBaseURL}/settings`)
    settings.value = response.data.data ?? response.data
  } catch {
    // The server still enforces the fee; keep the page usable with defaults.
  }
}

const refreshUser = async () => {
  if (!authStore.isLoggedIn) return

  try {
    const response = await apiStore.getAuthUser()
    authStore.currentUser = response.data.data ?? response.data
  } catch {
    // Keep the cached user if the refresh fails.
  }
}

const startQueue = async () => {
  if (searching.value || !canSearch.value) return

  if (!hasEnoughBalance.value) {
    toast.error(`Saldo insuficiente. Precisas de ${entryFee.value} Ð para jogar ranked.`)

    return
  }

  searching.value = true

  try {
    const gameID = await gameStore.findRankedGame(format.value)

    if (gameID === null) {
      toast.error(gameStore.lastError?.message ?? 'Não foi possível entrar na fila ranked.')

      return
    }

    router.push(`/game/${gameID}`)
  } finally {
    searching.value = false
  }
}

onMounted(() => {
  socketStore.init()
  gameStore.init()
  loadSettings()
  refreshUser()
})
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <h1 class="text-center text-3xl font-extrabold">Jogar ranked</h1>

    <p class="mt-3 text-center text-muted-foreground">
      Partidas com relógio e Elo por formato. Cada jogador paga uma taxa de
      entrada e o vencedor recebe o prémio.
    </p>

    <div
      v-if="!authStore.isLoggedIn"
      class="mx-auto mt-8 max-w-xl rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Precisas de conta</p>
      <p class="mt-2 text-sm text-muted-foreground">
        O ranked só está disponível para jogadores registados, para que o
        resultado possa alterar o rating.
      </p>
      <div class="mt-5 flex justify-center gap-3">
        <Button as-child>
          <RouterLink to="/login">Entrar</RouterLink>
        </Button>
        <Button as-child variant="outline" class="border-foreground">
          <RouterLink to="/register">Criar conta</RouterLink>
        </Button>
      </div>
    </div>

    <section v-else class="mt-8 rounded-xl border bg-card p-5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-bold">Escolhe o formato</h2>
        <span class="text-sm text-muted-foreground">
          {{ socketStore.connected ? 'Ligado ao servidor' : 'A ligar ao servidor…' }}
        </span>
      </div>

      <div
        class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#A9C98A] bg-[#F0F8E8] px-4 py-3 text-sm"
      >
        <div class="flex flex-wrap gap-x-6 gap-y-1">
          <p>
            Taxa de entrada:
            <strong class="tabular-nums">{{ entryFee }} Ð</strong>
          </p>
          <p>
            Prémio do vencedor:
            <strong class="tabular-nums">{{ prize }} Ð</strong>
          </p>
          <p>
            Saldo:
            <strong class="tabular-nums">{{ balance }} Ð</strong>
          </p>
        </div>
        <p v-if="!hasEnoughBalance" class="font-semibold text-red-700">
          Saldo insuficiente.
          <RouterLink to="/wallet" class="underline">Carregar carteira</RouterLink>
        </p>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <button
          v-for="item in formats"
          :key="item.id"
          type="button"
          class="rounded-xl border-2 p-4 text-left transition-colors"
          :class="
            format === item.id
              ? 'border-primary bg-secondary'
              : 'border-border bg-card hover:border-primary/60'
          "
          :aria-pressed="format === item.id"
          @click="format = item.id"
        >
          <div class="flex items-baseline justify-between gap-2">
            <strong class="text-base">{{ item.label }}</strong>
            <span class="text-sm tabular-nums text-muted-foreground">{{ item.short }}</span>
          </div>
          <p class="mt-2 text-sm text-muted-foreground">{{ item.description }}</p>
          <p class="mt-3 text-sm font-semibold">
            Elo: <span class="tabular-nums">{{ myRating(item.id) }}</span>
            <span
              v-if="isProvisional(item.id)"
              class="ml-2 rounded-full bg-card px-2 py-0.5 text-[11px] text-primary"
            >
              Provisório
            </span>
          </p>
        </button>
      </div>

      <div class="mt-6 flex flex-wrap items-center gap-3">
        <Button size="lg" :disabled="searching || !canSearch" @click="startQueue">
          {{ searching ? 'A procurar…' : 'Procurar partida' }}
        </Button>
        <p class="text-sm text-muted-foreground">
          Vais ficar à espera até outro jogador escolher o mesmo formato. A taxa
          é debitada aos dois jogadores quando a partida começa.
        </p>
      </div>

      <ul class="mt-6 space-y-2 text-sm text-muted-foreground">
        <li>• O relógio corre no servidor; esgotar o tempo é derrota.</li>
        <li>• Desistência e empate por acordo também contam para o Elo.</li>
        <li>• O Elo é independente por formato: Blitz, Rapid e Classical.</li>
        <li>• Em empate ou partida anulada, a taxa de entrada é devolvida aos dois jogadores.</li>
        <li>
          • O emparelhamento começa perto do teu rating e alarga a janela
          enquanto esperas. Contas provisórias têm uma janela maior.
        </li>
      </ul>
    </section>

    <p class="mt-8 text-center text-sm text-muted-foreground">
      Procuras uma partida sem rating?
      <RouterLink to="/play" class="font-semibold text-primary underline">
        Jogar casual
      </RouterLink>
    </p>
  </div>
</template>
