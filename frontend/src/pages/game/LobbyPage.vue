<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  Check,
  Gamepad2,
  KeyRound,
  Lock,
  RefreshCw,
  Sparkles,
  Swords,
  Users,
} from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { toast } from 'vue-sonner'
import { TIME_CONTROLS, useGameStore, timeControlLabel } from '@/stores/game'
import { useSocketStore } from '@/stores/socket'
import { useAuthStore } from '@/stores/auth'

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

const ratingFormatFor = (id) =>
  ['blitz', 'rapid', 'classical'].includes(id) ? id : 'rapid'

const myRatingFor = (id) => {
  const format = ratingFormatFor(id)
  const raw =
    authStore.currentUser?.ratings?.[format]?.rating ??
    socketStore.identity?.ratings?.[format]?.rating

  if (raw === null || raw === undefined || raw === '') return null

  const rating = Number(raw)

  return Number.isFinite(rating) ? rating : null
}

const ratingLabel = (game) => {
  if (game.ratingWindow === null || game.ratingWindow === undefined) {
    return 'Rating: não importa'
  }

  return `Rating: ±${game.ratingWindow}`
}

const isMyTable = (game) =>
  String(game.creatorID ?? '') !== '' &&
  String(game.creatorID) === String(socketStore.identity?.id ?? '')

// Rating-window tables are only visible to authenticated players inside the
// creator's window. The server already filters the lobby; this keeps the
// rendered list correct while the user identity refreshes.
const canSeeWindowedGame = (game) => {
  if (game.ratingWindow === null || game.ratingWindow === undefined) return true
  if (isMyTable(game)) return true
  if (socketStore.isGuest) return false

  const mine = myRatingFor(game.timeControl)

  if (mine === null) return false

  if (
    game.creatorRating === null ||
    game.creatorRating === undefined ||
    game.creatorRating === ''
  ) {
    return false
  }

  const creatorRating = Number(game.creatorRating)

  if (!Number.isFinite(creatorRating)) return false

  return Math.abs(mine - creatorRating) <= game.ratingWindow
}

const matchesRatingFilter = (game) => {
  if (filterRating.value !== 'window') return true
  if (game.ratingWindow === null || game.ratingWindow === undefined) return true

  return canSeeWindowedGame(game)
}

const openGames = computed(() =>
  socketStore.lobby.filter((game) => {
    if (game.status === 'finished' || game.mode === 'ranked' || game.private) {
      return false
    }

    if (!canSeeWindowedGame(game)) {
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

const creatorPhoto = (game) =>
  game.players?.white?.photo_url ?? game.players?.black?.photo_url ?? null

const initials = (name) =>
  String(name ?? '?')
    .split(/[\s_.-]+/)
    .filter(Boolean)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase() || '?'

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
      ratingWindow: socketStore.isGuest
        ? null
        : ratingMode.value === 'window'
          ? ratingWindow.value
          : null,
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

  createInterval.value = setInterval(refresh, 15000)
})

onUnmounted(() => {
  if (createInterval.value !== null) clearInterval(createInterval.value)
})
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-3xl font-extrabold">
          <Gamepad2 class="size-7 text-primary" />
          Jogar casual
        </h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Partidas online sem entrada e sem alterar o rating. Cria uma sala ou
          entra numa que esteja à espera de oponente.
        </p>
      </div>

      <span
        class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold"
        :class="
          socketStore.isOnline
            ? 'border-green-200 bg-green-50 text-green-700'
            : 'border-amber-200 bg-amber-50 text-amber-800'
        "
      >
        <span
          class="size-2 rounded-full"
          :class="socketStore.isOnline ? 'bg-green-600' : 'animate-pulse bg-amber-500'"
        ></span>
        {{ socketStore.isOnline ? 'Servidor online' : 'A ligar ao servidor…' }}
      </span>
    </div>

    <p
      v-if="!socketStore.isOnline"
      class="mt-4 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3 text-center text-sm font-semibold"
    >
      A ligar ao servidor de jogo…
    </p>

    <div
      v-else-if="socketStore.isGuest"
      class="mt-4 flex flex-wrap items-center justify-center gap-2 rounded-xl border bg-card px-4 py-3 text-center text-sm"
    >
      <span>
        Estás como <b>{{ socketStore.identity.name }}</b>. Partidas entre
        convidados não ficam guardadas no histórico.
      </span>
      <Button as-child size="sm" variant="outline" class="border-foreground/25">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <section class="mt-8 overflow-hidden rounded-xl border bg-card shadow-sm">
      <div class="flex items-start gap-3 border-b bg-background/40 px-5 py-4">
        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-secondary text-primary">
          <Swords class="size-5" />
        </span>
        <div>
          <h2 class="text-lg font-bold">Criar sala</h2>
          <p class="text-sm text-muted-foreground">
            Escolhe o ritmo e as preferências da partida.
          </p>
        </div>
      </div>

      <div class="p-5">
        <div>
          <h3 class="text-sm font-semibold text-muted-foreground">Tempo</h3>

          <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <button
              v-for="item in TIME_CONTROLS"
              :key="item.id"
              type="button"
              class="relative rounded-xl border-2 p-4 text-center transition-all"
              :class="
                timeControl === item.id
                  ? 'border-primary bg-secondary shadow-sm'
                  : 'border-border bg-card hover:border-primary/60'
              "
              :aria-pressed="timeControl === item.id"
              @click="timeControl = item.id"
            >
              <span
                v-if="timeControl === item.id"
                class="absolute right-2 top-2 grid size-5 place-items-center rounded-full bg-primary text-primary-foreground"
              >
                <Check class="size-3" />
              </span>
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

        <div v-if="!socketStore.isGuest" class="mt-5">
          <h3 class="text-sm font-semibold text-muted-foreground">
            Rating do adversário
          </h3>

          <div class="mt-2 flex flex-wrap gap-3">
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

          <div v-if="ratingMode === 'window'" class="mt-3 flex flex-wrap gap-2">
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

          <p class="mt-2 text-xs text-muted-foreground">
            Salas com janela de rating só ficam visíveis e acessíveis a jogadores
            autenticados dentro dessa margem. Convidados não podem usar este filtro.
          </p>
        </div>

        <div
          class="mt-5 rounded-xl border p-4 transition-colors"
          :class="privateTable ? 'border-primary bg-secondary/40' : 'border-dashed'"
        >
          <label class="flex items-start gap-3 text-left">
            <input v-model="privateTable" type="checkbox" class="mt-1 size-4 accent-[#4F7A35]" />
            <span>
              <strong class="flex items-center gap-1.5 text-sm">
                <Lock class="size-4 text-primary" />
                Sala privada
              </strong>
              <span class="text-sm text-muted-foreground">
                Não aparece no lobby. Partilha apenas o código com o teu adversário.
              </span>
            </span>
          </label>
        </div>

        <div class="mt-6">
          <Button
            size="lg"
            :disabled="creating || !socketStore.isOnline"
            @click="createGame"
          >
            {{ creating ? 'A criar…' : 'Criar sala' }}
          </Button>
        </div>
      </div>
    </section>

    <div class="mt-6 grid gap-6 md:grid-cols-2">
      <section class="rounded-xl border bg-card p-5">
        <div class="flex items-start gap-3">
          <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-secondary text-primary">
            <KeyRound class="size-5" />
          </span>
          <div>
            <h2 class="text-lg font-bold">Entrar com código</h2>
            <p class="mt-1 text-sm text-muted-foreground">
              Recebeste um código de uma sala privada? Introduz aqui.
            </p>
          </div>
        </div>

        <form class="mt-4 flex flex-wrap gap-2" @submit.prevent="enterByCode()">
          <input
            v-model="joinCode"
            type="text"
            maxlength="12"
            placeholder="Ex.: K7M2QP"
            class="min-w-0 flex-1 rounded-md border border-border bg-background px-3 py-2 text-sm font-semibold uppercase tracking-widest"
          />
          <Button type="submit" :disabled="joiningCode || !joinCode || !socketStore.isOnline">
            {{ joiningCode ? 'A entrar…' : 'Entrar' }}
          </Button>
        </form>
      </section>

      <section class="flex flex-col justify-between rounded-xl border bg-card p-5">
        <div class="flex items-start gap-3">
          <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-secondary text-primary">
            <Sparkles class="size-5" />
          </span>
          <div>
            <h2 class="text-lg font-bold">Treino</h2>
            <p class="mt-1 text-sm text-muted-foreground">
              Queres treinar regras ou jogar contra o bot?
            </p>
          </div>
        </div>

        <div class="mt-4">
          <Button as-child variant="outline" class="border-foreground">
            <RouterLink to="/training">Ir para Treino</RouterLink>
          </Button>
        </div>
      </section>
    </div>

    <section class="mt-8">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="flex items-center gap-2 text-xl font-bold">
            <Users class="size-5 text-primary" />
            Salas abertas
            <span class="rounded-full bg-secondary px-2.5 py-0.5 text-xs font-semibold text-primary tabular-nums">
              {{ openGames.length }}
            </span>
          </h2>
          <p class="mt-1 text-sm text-muted-foreground">
            Entra numa partida à espera de oponente ou assiste a uma em curso.
          </p>
        </div>

        <Button variant="outline" class="border-foreground" @click="refresh">
          <RefreshCw class="size-4" />
          Atualizar
        </Button>
      </div>

      <div class="mt-4 overflow-hidden rounded-xl border bg-card">
        <div class="flex flex-wrap gap-2 border-b bg-background/40 px-4 py-3">
          <select
            v-model="filterFormat"
            class="rounded-md border border-border bg-background px-3 py-1.5 text-sm"
          >
            <option v-for="option in formatOptions" :key="option.id" :value="option.id">
              {{ option.label }}
            </option>
          </select>

          <select
            v-if="!socketStore.isGuest"
            v-model="filterRating"
            class="rounded-md border border-border bg-background px-3 py-1.5 text-sm"
          >
            <option value="all">Qualquer rating</option>
            <option value="window">Dentro da janela de rating</option>
          </select>
        </div>

        <div
          v-if="openGames.length === 0"
          class="px-5 py-10 text-center text-sm text-muted-foreground"
        >
          Não há salas abertas com estes filtros. Cria uma e espera pelo oponente.
        </div>

        <ul v-else class="divide-y">
          <li
            v-for="game in openGames"
            :key="game.id"
            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-background/40"
          >
            <div class="flex min-w-0 items-center gap-3">
              <img
                v-if="creatorPhoto(game)"
                :src="creatorPhoto(game)"
                alt=""
                aria-hidden="true"
                class="size-9 shrink-0 rounded-full border border-[#B9CFA6] object-cover"
              />
              <span
                v-else
                class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary text-xs font-bold text-primary"
              >
                {{ initials(creatorName(game)) }}
              </span>
              <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-2 font-semibold">
                  <span class="truncate">{{ creatorName(game) }}</span>
                  <span
                    v-if="isMyTable(game)"
                    class="rounded-full bg-secondary px-2 py-0.5 text-xs font-semibold text-primary"
                  >
                    Tua
                  </span>
                  <span
                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                    :class="
                      game.status === 'waiting'
                        ? 'bg-amber-100 text-amber-800'
                        : 'bg-green-100 text-green-800'
                    "
                  >
                    {{ game.status === 'waiting' ? 'À espera de oponente' : 'A decorrer' }}
                  </span>
                </p>
                <p class="mt-0.5 text-sm text-muted-foreground">
                  {{ timeControlLabel(game.timeControl) }} · {{ ratingLabel(game) }}
                </p>
              </div>
            </div>

            <Button
              size="sm"
              :variant="game.status === 'waiting' && !isMyTable(game) ? 'default' : 'outline'"
              :class="game.status === 'waiting' && !isMyTable(game) ? '' : 'border-foreground'"
              @click="openGame(game)"
            >
              {{ actionLabel(game) }}
            </Button>
          </li>
        </ul>
      </div>
    </section>
  </div>
</template>
