<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const stats = ref(null)
const loading = ref(false)
const error = ref(null)

const formats = [
  { id: 'blitz', label: 'Blitz' },
  { id: 'rapid', label: 'Rapid' },
  { id: 'classical', label: 'Classical' },
]

const summary = computed(() => stats.value?.summary ?? { games: 0, wins: 0, losses: 0, draws: 0, win_rate: 0 })

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/stats`)
    stats.value = response.data.data ?? response.data
  } catch {
    error.value = 'Não foi possível carregar as estatísticas.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <h1 class="text-3xl font-extrabold">Estatísticas</h1>
    <p class="mt-2 text-muted-foreground">Resumo das tuas partidas terminadas, por formato.</p>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-8 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Entra para ver as tuas estatísticas</p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <p v-else-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

    <p v-else-if="error" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </p>

    <template v-else>
      <div class="mt-6 grid gap-3 sm:grid-cols-4">
        <div class="rounded-xl border bg-card p-4">
          <p class="text-sm text-muted-foreground">Partidas</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ summary.games }}</p>
        </div>
        <div class="rounded-xl border bg-card p-4">
          <p class="text-sm text-muted-foreground">Vitórias</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-green-700">{{ summary.wins }}</p>
        </div>
        <div class="rounded-xl border bg-card p-4">
          <p class="text-sm text-muted-foreground">Derrotas</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-red-700">{{ summary.losses }}</p>
        </div>
        <div class="rounded-xl border bg-card p-4">
          <p class="text-sm text-muted-foreground">Win rate</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ summary.win_rate }}%</p>
        </div>
      </div>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Por formato</h2>

        <div class="mt-4 overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="text-muted-foreground">
              <tr>
                <th class="py-2 pr-3 font-semibold">Formato</th>
                <th class="py-2 pr-3 font-semibold">Rating</th>
                <th class="py-2 pr-3 font-semibold">Partidas</th>
                <th class="py-2 pr-3 font-semibold">V</th>
                <th class="py-2 pr-3 font-semibold">D</th>
                <th class="py-2 font-semibold">E</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in formats" :key="item.id" class="border-t">
                <td class="py-2 pr-3 font-semibold">{{ item.label }}</td>
                <td class="py-2 pr-3 tabular-nums">{{ stats?.ratings?.[item.id] ?? 1000 }}</td>
                <td class="py-2 pr-3 tabular-nums">{{ stats?.formats?.[item.id]?.games ?? 0 }}</td>
                <td class="py-2 pr-3 tabular-nums text-green-700">{{ stats?.formats?.[item.id]?.wins ?? 0 }}</td>
                <td class="py-2 pr-3 tabular-nums text-red-700">{{ stats?.formats?.[item.id]?.losses ?? 0 }}</td>
                <td class="py-2 tabular-nums">{{ stats?.formats?.[item.id]?.draws ?? 0 }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <p class="mt-4 text-xs text-muted-foreground">
          V = vitórias, D = derrotas, E = empates. Apenas partidas terminadas.
        </p>
      </section>
    </template>
  </div>
</template>
