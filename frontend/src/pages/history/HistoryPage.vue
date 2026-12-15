<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const games = ref([])
const loading = ref(false)
const error = ref(null)

const myID = computed(() => String(authStore.currentUser?.id ?? ''))

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/games`, {
      params: { mine: 1, status: 'finished' },
    })

    games.value = response.data.data ?? []
  } catch {
    error.value = 'Não foi possível carregar o histórico.'
  } finally {
    loading.value = false
  }
}

const opponent = (game) => {
  return String(game.white_player?.id) === myID.value
    ? game.black_player
    : game.white_player
}

const outcome = (game) => {
  if (game.result === 'draw') return { label: 'Empate', tone: 'text-muted-foreground' }

  const iAmWhite = String(game.white_player?.id) === myID.value
  const won = (game.result === 'white' && iAmWhite) || (game.result === 'black' && !iAmWhite)

  return won
    ? { label: 'Vitória', tone: 'text-green-700' }
    : { label: 'Derrota', tone: 'text-red-700' }
}

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value))
}

const ratingDelta = (game) => {
  const delta = game?.rating_delta

  return typeof delta === 'number' && Number.isFinite(delta) ? delta : null
}

const formatRatingDelta = (delta) => `${delta > 0 ? '+' : ''}${delta} rating`

const ratingTone = (delta) => {
  if (delta > 0) return 'text-green-700'
  if (delta < 0) return 'text-red-700'

  return 'text-muted-foreground'
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Histórico</h1>
        <p class="mt-2 text-muted-foreground">
          Partidas terminadas em que participaste. Abre uma partida para rever os lances.
        </p>
      </div>

      <Button
        v-if="authStore.isLoggedIn"
        variant="outline"
        class="border-foreground"
        :disabled="loading"
        @click="load"
      >
        Atualizar
      </Button>
    </div>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-8 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Entra para ver o teu histórico</p>
      <p class="mt-2 text-sm text-muted-foreground">
        Só os jogadores com conta guardam partidas e lances.
      </p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <p v-else-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

    <p v-else-if="error" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </p>

    <div
      v-else-if="games.length === 0"
      class="mt-8 rounded-xl border bg-card px-5 py-10 text-center text-muted-foreground"
    >
      Ainda não há partidas terminadas. Joga uma partida casual ou ranked.
    </div>

    <ul v-else class="mt-6 space-y-3">
      <li v-for="game in games" :key="game.id" class="rounded-xl border bg-card p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <p class="truncate font-bold">
              {{ opponent(game)?.name ?? 'Oponente' }}
              <span v-if="game.is_rated" class="ml-2 rounded-full bg-secondary px-2 py-0.5 text-[11px] text-primary">
                Ranked
              </span>
            </p>
            <p class="mt-1 text-sm text-muted-foreground">
              {{ timeControlLabel(game.time_control) }} ·
              {{ game.moves_count ?? 0 }} lances ·
              {{ formatDate(game.finished_at ?? game.created_at) }}
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <span
              v-if="ratingDelta(game) !== null"
              class="text-sm font-bold tabular-nums"
              :class="ratingTone(ratingDelta(game))"
              title="Variação do rating nesta partida"
            >
              {{ formatRatingDelta(ratingDelta(game)) }}
            </span>
            <span class="text-sm font-bold" :class="outcome(game).tone">
              {{ outcome(game).label }}
            </span>
            <Button as-child variant="outline" size="sm" class="border-foreground">
              <RouterLink :to="`/history/${game.id}`">Rever</RouterLink>
            </Button>
          </div>
        </div>
      </li>
    </ul>
  </div>
</template>
