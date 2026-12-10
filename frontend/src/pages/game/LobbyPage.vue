<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { Button } from '@/components/ui/button'
import { toast } from 'vue-sonner'
import { TIME_CONTROLS, useGameStore, timeControlLabel } from '@/stores/game'
import { useSocketStore } from '@/stores/socket'

const router = useRouter()
const socketStore = useSocketStore()
const gameStore = useGameStore()

const timeControl = ref('rapid')
const preferredColor = ref('random')
const creating = ref(false)

const colorOptions = [
  { id: 'random', label: 'Aleatório' },
  { id: 'white', label: 'Brancas' },
  { id: 'black', label: 'Pretas' },
]

const openGames = computed(() =>
  socketStore.lobby.filter((game) => game.status !== 'finished' && game.mode !== 'ranked'),
)

const creatorName = (game) =>
  game.players.white?.name ?? game.players.black?.name ?? '—'

const isMyTable = (game) => game.creatorID === socketStore.identity?.id

const actionLabel = (game) => {
  if (isMyTable(game)) return 'Abrir'
  if (game.status === 'waiting') return 'Entrar'

  return 'Assistir'
}

const refresh = () => socketStore.refreshLobby()

const createGame = async () => {
  if (creating.value) return

  creating.value = true

  try {
    const gameID = await gameStore.createGame({
      timeControl: timeControl.value,
      preferredColor: preferredColor.value,
    })

    if (gameID === null) {
      toast.error('Não foi possível criar a partida. Verifica a ligação.')

      return
    }

    router.push(`/game/${gameID}`)
  } finally {
    creating.value = false
  }
}

const openGame = (game) => {
  const query = game.status === 'waiting' ? {} : { spectator: '1' }

  router.push({ path: `/game/${game.id}`, query })
}

const createInterval = ref(null)

onMounted(() => {
  socketStore.init()
  gameStore.init()
  socketStore.refreshLobby()

  createInterval.value = setInterval(refresh, 15000)
})

onUnmounted(() => {
  if (createInterval.value !== null) clearInterval(createInterval.value)
})
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <h1 class="text-center text-3xl font-extrabold">Jogar casual</h1>

    <p class="mt-3 text-center text-muted-foreground">
      Partidas online sem entrada e sem alterar o rating. Cria uma mesa ou
      entra numa que esteja à espera de oponente.
    </p>

    <p
      v-if="!socketStore.isOnline"
      class="mx-auto mt-4 max-w-xl rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3 text-center text-sm font-semibold"
    >
      A ligar ao servidor de jogo…
    </p>

    <div
      v-else-if="socketStore.isGuest"
      class="mx-auto mt-4 flex max-w-xl flex-wrap items-center justify-center gap-2 rounded-xl border bg-card px-4 py-3 text-center text-sm"
    >
      <span>
        Estás como <b>{{ socketStore.identity.name }}</b>. Partidas entre
        convidados não ficam guardadas no histórico.
      </span>
      <RouterLink to="/login" class="font-semibold text-primary underline">
        Entrar
      </RouterLink>
    </div>

    <section class="mt-8 rounded-xl border bg-card p-5">
      <h2 class="text-lg font-bold">Criar mesa</h2>

      <div class="mt-4">
        <h3 class="text-sm font-semibold text-muted-foreground">Tempo</h3>

        <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <button
            v-for="item in TIME_CONTROLS"
            :key="item.id"
            type="button"
            class="rounded-xl border-2 p-4 text-center transition-colors"
            :class="
              timeControl === item.id
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="timeControl === item.id"
            @click="timeControl = item.id"
          >
            <strong class="block">{{ item.label }}</strong>
            <span class="mt-1 block text-sm tabular-nums text-muted-foreground">
              {{ item.short }}
            </span>
          </button>
        </div>
      </div>

      <div class="mt-5">
        <h3 class="text-sm font-semibold text-muted-foreground">Cor</h3>

        <div class="mt-2 flex flex-wrap gap-3">
          <button
            v-for="item in colorOptions"
            :key="item.id"
            type="button"
            class="rounded-xl border-2 px-5 py-2.5 text-sm font-semibold transition-colors"
            :class="
              preferredColor === item.id
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="preferredColor === item.id"
            @click="preferredColor = item.id"
          >
            {{ item.label }}
          </button>
        </div>
      </div>

      <div class="mt-6">
        <Button
          size="lg"
          :disabled="creating || !socketStore.isOnline"
          @click="createGame"
        >
          {{ creating ? 'A criar…' : 'Criar mesa' }}
        </Button>
      </div>
    </section>

    <section class="mt-8">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-bold">Mesas abertas</h2>
        <Button variant="outline" size="sm" @click="refresh">Atualizar</Button>
      </div>

      <p
        v-if="openGames.length === 0"
        class="mt-4 rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
      >
        Não há mesas abertas. Cria uma e espera pelo oponente.
      </p>

      <ul v-else class="mt-4 divide-y rounded-xl border bg-card">
        <li
          v-for="game in openGames"
          :key="game.id"
          class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
        >
          <div class="min-w-0">
            <p class="font-semibold">
              {{ creatorName(game) }}
              <span
                v-if="isMyTable(game)"
                class="ml-2 rounded-full bg-secondary px-2 py-0.5 text-xs text-primary"
              >
                Tua
              </span>
            </p>
            <p class="text-sm text-muted-foreground">
              {{ timeControlLabel(game.timeControl) }} ·
              {{ game.status === 'waiting' ? 'À espera de oponente' : 'A decorrer' }}
            </p>
          </div>

          <Button size="sm" variant="outline" @click="openGame(game)">
            {{ actionLabel(game) }}
          </Button>
        </li>
      </ul>
    </section>

    <p class="mt-8 text-center text-sm text-muted-foreground">
      Queres treinar regras ou jogar contra o bot?
      <RouterLink to="/training" class="font-semibold text-primary underline">
        Ir para Treino
      </RouterLink>
    </p>
  </div>
</template>
