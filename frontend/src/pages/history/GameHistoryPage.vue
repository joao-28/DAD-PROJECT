<script setup>
import { computed, inject, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { timeControlLabel } from '@/stores/game'
import {
  fetchMyGames,
  formatGameDate,
  gameOutcome,
} from '@/lib/matchHistory'

const apiBaseURL = inject('apiBaseURL', '/api')
const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()

const games = ref([])
const loading = ref(false)
const error = ref('')
const lastPage = ref(1)

let requestVersion = 0
let controller = null

const page = computed(() => {
  const value = Number(route.query.page ?? 1)

  return Number.isSafeInteger(value) && value > 0
    ? value
    : 1
})

const load = async () => {
  const version = ++requestVersion

  controller?.abort()

  games.value = []
  error.value = ''
  loading.value = false

  if (!authStore.isLoggedIn) return

  const request = new AbortController()

  controller = request
  loading.value = true

  try {
    const result = await fetchMyGames(
      apiBaseURL,
      page.value,
      request.signal,
    )

    if (version !== requestVersion) return

    games.value = result.games
    lastPage.value = result.lastPage
  } catch (failure) {
    if (
      version !== requestVersion ||
      request.signal.aborted
    ) {
      return
    }

    error.value = failure.response?.status === 401
      ? 'A sessão expirou. Volta a iniciar sessão para consultar o histórico.'
      : 'Não foi possível carregar o histórico. Tenta novamente.'
  } finally {
    if (version === requestVersion) {
      loading.value = false
    }
  }
}

const opponent = (game) => {
  const amWhite =
    String(game.white_player?.id) ===
    String(authStore.currentUser?.id)

  return amWhite
    ? game.black_player?.name ?? 'Utilizador removido'
    : game.white_player?.name ?? 'Utilizador removido'
}

const myColor = (game) =>
  String(game.white_player?.id) ===
  String(authStore.currentUser?.id)
    ? 'Brancas'
    : 'Pretas'

const changePage = (next) => {
  router.push({
    name: 'match-history',
    query: { page: next },
  })
}

watch(
  [page, () => authStore.currentUser?.id],
  load,
  { immediate: true },
)

onUnmounted(() => {
  requestVersion++
  controller?.abort()
})
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-3xl font-extrabold">
        Histórico de partidas
      </h1>

      <Button
        v-if="authStore.isLoggedIn"
        variant="outline"
        :disabled="loading"
        @click="load"
      >
        Atualizar
      </Button>
    </div>

    <p class="mt-2 text-muted-foreground">
      Consulta os resultados e revê as jogadas dos teus jogos.
    </p>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-6 rounded-xl border bg-card p-6"
    >
      <p>Inicia sessão para consultar o teu histórico.</p>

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
      class="mt-6"
    >
      A carregar o histórico…
    </p>

    <div
      v-else-if="error"
      role="alert"
      class="mt-6 rounded-xl border bg-card p-6"
    >
      <p>{{ error }}</p>

      <Button
        class="mt-3"
        variant="outline"
        @click="load"
      >
        Tentar novamente
      </Button>
    </div>

    <template v-else>
      <p
        v-if="games.length === 0"
        class="mt-6 rounded-xl border border-dashed p-6"
      >
        Ainda não há partidas nesta página do teu histórico.
      </p>

      <div
        v-else
        class="mt-6 overflow-x-auto rounded-xl border bg-card"
      >
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            As tuas partidas terminadas
          </caption>

          <thead class="border-b bg-muted/50">
            <tr>
              <th class="p-4" scope="col">Data</th>
              <th class="p-4" scope="col">Adversário</th>
              <th class="p-4" scope="col">Cor</th>
              <th class="p-4" scope="col">Resultado</th>
              <th class="p-4" scope="col">Tempo</th>
              <th class="p-4" scope="col">Jogadas</th>
              <th class="p-4" scope="col">
                <span class="sr-only">Rever</span>
              </th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="game in games"
              :key="game.id"
              class="border-b last:border-b-0"
            >
              <td class="whitespace-nowrap p-4">
                {{ formatGameDate(game.finished_at) }}
              </td>

              <td class="p-4 font-semibold">
                {{ opponent(game) }}
              </td>

              <td class="p-4">
                {{ myColor(game) }}
              </td>

              <td class="p-4 font-semibold">
                {{ gameOutcome(game, authStore.currentUser?.id) }}
              </td>

              <td class="whitespace-nowrap p-4">
                {{ timeControlLabel(game.time_control) }}
              </td>

              <td class="p-4 tabular-nums">
                {{ game.moves_count ?? '—' }}
              </td>

              <td class="whitespace-nowrap p-4">
                <RouterLink
                  v-if="game.history_available"
                  :to="{
                    name: 'match-history-replay',
                    params: { id: game.id },
                  }"
                  class="font-semibold text-primary underline"
                >
                  Rever o jogo
                </RouterLink>

                <span
                  v-else
                  class="text-muted-foreground"
                >
                  Sem jogadas guardadas
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="lastPage > 1 || page > 1"
        class="mt-5 flex items-center justify-center gap-4"
      >
        <Button
          variant="outline"
          :disabled="page <= 1"
          @click="changePage(page - 1)"
        >
          Anterior
        </Button>

        <span class="text-sm">
          Página {{ page }} de {{ lastPage }}
        </span>

        <Button
          variant="outline"
          :disabled="page >= lastPage"
          @click="changePage(page + 1)"
        >
          Seguinte
        </Button>
      </div>
    </template>
  </div>
</template>