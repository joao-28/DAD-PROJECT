<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { Button } from '@/components/ui/button'
import { toast } from 'vue-sonner'
import { TIME_CONTROLS, useGameStore, timeControlLabel } from '@/stores/game'
import { useSocketStore } from '@/stores/socket'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const socketStore = useSocketStore()
const gameStore = useGameStore()
const authStore = useAuthStore()

const timeControl = ref('rapid')
const preferredColor = ref('random')
const privateTable = ref(false)
const ratingMode = ref('any')
const ratingWindow = ref(200)
const creating = ref(false)

const joinCode = ref('')
const joiningCode = ref(false)

const filterFormat = ref('all')
const filterRating = ref('all')

const colorOptions = [
  { id: 'random', label: 'Aleatório' },
  { id: 'white', label: 'Brancas' },
  { id: 'black', label: 'Pretas' },
]

const windowOptions = [
  { value: 100, label: '±100' },
  { value: 200, label: '±200' },
  { value: 400, label: '±400' },
]

const formatOptions = [
  { id: 'all', label: 'Todos os formatos' },
  { id: 'none', label: 'Sem tempo' },
  { id: 'blitz', label: 'Blitz' },
  { id: 'rapid', label: 'Rapid' },
  { id: 'classical', label: 'Classical' },
]

const GUEST_RATING = 1000

const ratingFormatFor = (id) =>
  ['blitz', 'rapid', 'classical'].includes(id) ? id : 'rapid'

const myRatingFor = (id) => {
  const mine = authStore.currentUser?.ratings?.[ratingFormatFor(id)]?.rating

  if (mine !== null && mine !== undefined) return mine

  // Guests have no persisted Elo, so casual rating windows use a neutral
  // provisional value. This keeps the filter and the table window meaningful
  // for them instead of silently accepting every match.
  return socketStore.isGuest ? GUEST_RATING : null
}

const ratingLabel = (game) => {
  if (game.ratingWindow === null || game.ratingWindow === undefined) {
    return 'Rating: não importa'
  }

  return `Rating: ±${game.ratingWindow}`
}

const matchesRatingFilter = (game) => {
  if (filterRating.value !== 'window') return true
  if (game.ratingWindow === null || game.ratingWindow === undefined) return true
  if (game.creatorRating === null || game.creatorRating === undefined) return true

  const mine = myRatingFor(game.timeControl)

  if (mine === null) return true

  return Math.abs(mine - game.creatorRating) <= game.ratingWindow
}

const openGames = computed(() =>
  socketStore.lobby.filter((game) => {
    if (game.status === 'finished' || game.mode === 'ranked' || game.private) {
      return false
    }

    if (filterFormat.value !== 'all' && game.timeControl !== filterFormat.value) {
      return false
    }

    return matchesRatingFilter(game)
  }),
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
    const created = await gameStore.createGame({
      timeControl: timeControl.value,
      preferredColor: preferredColor.value,
      privateTable: privateTable.value,
      isPublic: !privateTable.value,
      ratingWindow: ratingMode.value === 'window' ? ratingWindow.value : null,
    })

    if (created === null) {
      toast.error(gameStore.lastError?.message ?? 'Não foi possível criar a partida.')

      return
    }

    router.push(`/game/${created.gameId}`)
  } finally {
    creating.value = false
  }
}

const openGame = (game) => {
  const query = game.status === 'waiting' ? {} : { spectator: '1' }

  router.push({ path: `/game/${game.id}`, query })
}

const enterByCode = async (code = joinCode.value) => {
  if (joiningCode.value || !socketStore.isOnline) return

  joiningCode.value = true

  try {
    const ok = await gameStore.joinByCode(code)

    if (!ok) {
      toast.error(gameStore.lastError?.message ?? 'Código inválido.')

      return
    }

    router.push(`/game/${gameStore.activeGameID}`)
  } finally {
    joiningCode.value = false
  }
}

const createInterval = ref(null)

onMounted(async () => {
  socketStore.init()
  gameStore.init()
  socketStore.refreshLobby()

  if (typeof route.query.code === 'string' && route.query.code.length > 0) {
    joinCode.value = route.query.code.toUpperCase()
    await enterByCode(joinCode.value)
  }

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

    <section class="mt-8 rounded-xl border bg-card p-5 text-center">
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

        <div class="mt-2 flex flex-wrap justify-center gap-3">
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

      <div class="mt-5">
        <h3 class="text-sm font-semibold text-muted-foreground">
          Rating do adversário
        </h3>

        <div class="mt-2 flex flex-wrap justify-center gap-3">
          <button
            type="button"
            class="rounded-xl border-2 px-5 py-2.5 text-sm font-semibold transition-colors"
            :class="
              ratingMode === 'any'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="ratingMode === 'any'"
            @click="ratingMode = 'any'"
          >
            Não importa
          </button>
          <button
            type="button"
            class="rounded-xl border-2 px-5 py-2.5 text-sm font-semibold transition-colors"
            :class="
              ratingMode === 'window'
                ? 'border-primary bg-secondary'
                : 'border-border bg-card hover:border-primary/60'
            "
            :aria-pressed="ratingMode === 'window'"
            @click="ratingMode = 'window'"
          >
            Perto do meu rating
          </button>
        </div>

        <div v-if="ratingMode === 'window'" class="mt-3 flex flex-wrap justify-center gap-2">
          <button
            v-for="option in windowOptions"
            :key="option.value"
            type="button"
            class="rounded-lg border px-4 py-1.5 text-sm font-semibold transition-colors"
            :class="
              ratingWindow === option.value
                ? 'border-primary bg-secondary text-primary'
                : 'border-border bg-card hover:border-primary/60'
            "
            @click="ratingWindow = option.value"
          >
            {{ option.label }}
          </button>
        </div>

        <p
          v-if="socketStore.isGuest && ratingMode === 'window'"
          class="mt-2 text-xs text-muted-foreground"
        >
          Como convidado usas um rating provisório de {{ GUEST_RATING }}.
        </p>
      </div>

      <div class="mt-5 rounded-xl border border-dashed p-4">
        <label class="flex items-start gap-3 text-left">
          <input v-model="privateTable" type="checkbox" class="mt-1 size-4" />
          <span>
            <strong class="block text-sm">Mesa privada</strong>
            <span class="text-sm text-muted-foreground">
              Não aparece no lobby. Partilha apenas o código com o teu adversário.
            </span>
          </span>
        </label>
      </div>

      <div class="mt-6 text-center">
        <Button
          size="lg"
          :disabled="creating || !socketStore.isOnline"
          @click="createGame"
        >
          {{ creating ? 'A criar…' : 'Criar mesa' }}
        </Button>
      </div>
    </section>

    <section class="mt-8 rounded-xl border bg-card p-5 text-center">
      <h2 class="text-lg font-bold">Entrar com código</h2>
      <p class="mt-1 text-sm text-muted-foreground">
        Recebeste um código de uma mesa privada? Introduz aqui.
      </p>

      <form class="mt-3 flex flex-wrap justify-center gap-2" @submit.prevent="enterByCode()">
        <input
          v-model="joinCode"
          type="text"
          maxlength="12"
          placeholder="Ex.: K7M2QP"
          class="w-44 rounded-md border border-border bg-background px-3 py-2 text-sm font-semibold uppercase tracking-widest"
        />
        <Button type="submit" :disabled="joiningCode || !joinCode || !socketStore.isOnline">
          {{ joiningCode ? 'A entrar…' : 'Entrar' }}
        </Button>
      </form>
    </section>

    <section class="mt-8">
      <div class="flex flex-wrap items-center justify-center gap-3">
        <h2 class="text-lg font-bold">Mesas abertas</h2>
        <Button variant="outline" size="sm" @click="refresh">Atualizar</Button>
      </div>

      <div class="mt-3 flex flex-wrap justify-center gap-2">
        <select
          v-model="filterFormat"
          class="rounded-md border border-border bg-background px-3 py-1.5 text-sm"
        >
          <option v-for="option in formatOptions" :key="option.id" :value="option.id">
            {{ option.label }}
          </option>
        </select>

        <select
          v-model="filterRating"
          class="rounded-md border border-border bg-background px-3 py-1.5 text-sm"
        >
          <option value="all">Qualquer rating</option>
          <option value="window">Dentro da janela de rating</option>
        </select>
      </div>

      <p
        v-if="openGames.length === 0"
        class="mt-4 rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
      >
        Não há mesas abertas com estes filtros. Cria uma e espera pelo oponente.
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
              {{ ratingLabel(game) }} ·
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
