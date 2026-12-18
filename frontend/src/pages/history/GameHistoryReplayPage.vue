<script setup>
import { computed, inject, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { Button } from '@/components/ui/button'
import GameReplay from '@/components/checkers/GameReplay.vue'
import MatchLayout from '@/components/game/MatchLayout.vue'
import PlayerBar from '@/components/game/PlayerBar.vue'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'
import {
  fetchSavedGame,
  getReplayMoves,
  gameOutcome,
  formatGameDate,
} from '@/lib/matchHistory'

const apiBaseURL = inject('apiBaseURL', '/api')
const authStore = useAuthStore()
const route = useRoute()

const game = ref(null)
const history = ref([])
const loading = ref(false)
const error = ref('')

let requestVersion = 0
let controller = null

const playerColor = computed(() =>
  String(game.value?.black_player?.id) ===
  String(authStore.currentUser?.id)
    ? 'black'
    : 'white',
)

const topName = computed(() =>
  playerColor.value === 'white'
    ? game.value?.black_player?.name ?? 'Pretas'
    : game.value?.white_player?.name ?? 'Brancas',
)

const bottomName = computed(() =>
  playerColor.value === 'white'
    ? game.value?.white_player?.name ?? 'Brancas'
    : game.value?.black_player?.name ?? 'Pretas',
)

const load = async () => {
  const version = ++requestVersion

  controller?.abort()

  game.value = null
  history.value = []
  error.value = ''
  loading.value = false

  if (!authStore.isLoggedIn) return

  const request = new AbortController()

  controller = request
  loading.value = true

  try {
    const saved = await fetchSavedGame(
      apiBaseURL,
      route.params.id,
      request.signal,
    )

    if (version !== requestVersion) return

    const moves = getReplayMoves(saved)

    game.value = saved
    history.value = moves
  } catch (failure) {
    if (
      version !== requestVersion ||
      request.signal.aborted
    ) {
      return
    }

    const status = failure.response?.status

    if (status === 401) {
      error.value = 'Inicia sessão para rever esta partida.'
    } else if (status === 403) {
      error.value = 'Não tens acesso a esta partida.'
    } else if (status === 404) {
      error.value = 'Partida não encontrada.'
    } else if (failure.response) {
      error.value = 'Não foi possível carregar esta partida.'
    } else if (failure.isAxiosError) {
      error.value =
        'Não foi possível contactar o servidor. Tenta novamente.'
    } else {
      error.value =
        failure.message || 'Não foi possível carregar esta partida.'
    }
  } finally {
    if (version === requestVersion) {
      loading.value = false
    }
  }
}

watch(
  [() => route.params.id, () => authStore.currentUser?.id],
  load,
  { immediate: true },
)

onUnmounted(() => {
  requestVersion++
  controller?.abort()
})
</script>

<template>
  <div
    v-if="!authStore.isLoggedIn"
    class="mx-auto max-w-xl px-4 py-12"
  >
    <p>Inicia sessão para rever uma partida do teu histórico.</p>

    <RouterLink
      to="/login"
      class="mt-3 inline-block font-semibold text-primary underline"
    >
      Entrar
    </RouterLink>
  </div>

  <p
    v-else-if="loading"
    role="status"
    class="py-12 text-center"
  >
    A carregar a partida…
  </p>

  <div
    v-else-if="error"
    role="alert"
    class="mx-auto max-w-xl px-4 py-12"
  >
    <p>{{ error }}</p>

    <Button
      class="mt-4"
      variant="outline"
      @click="load"
    >
      Tentar novamente
    </Button>

    <RouterLink
      to="/history"
      class="ml-4 font-semibold text-primary underline"
    >
      Voltar ao histórico
    </RouterLink>
  </div>

  <MatchLayout
    v-else-if="game"
    :title="`Partida #${game.id}`"
    :details="`${timeControlLabel(game.time_control)} · ${formatGameDate(game.finished_at)}`"
  >
    <template #board>
      <PlayerBar :name="topName" />

      <GameReplay
        :key="game.id"
        :history="history"
        :player-color="playerColor"
      />

      <PlayerBar :name="bottomName" />
    </template>

    <section class="rounded-xl border bg-card p-5">
      <h2 class="font-bold">
        {{ gameOutcome(game, authStore.currentUser?.id) }}
      </h2>

      <p class="mt-2 text-sm text-muted-foreground">
        Revê a partida com os botões ou a barra de navegação.
      </p>
    </section>

    <RouterLink
      to="/history"
      class="font-semibold text-primary underline"
    >
      Voltar ao histórico
    </RouterLink>
  </MatchLayout>
</template>