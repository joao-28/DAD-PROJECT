<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import FilterTabs from '@/components/FilterTabs.vue'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const modes = ['Blitz', 'Rapid', 'Classical']
const mode = ref('Rapid')

const fallbackRankings = {
  Blitz: [
    { name: 'Pedro_S', rating: 1760, games: 320 },
    { name: 'Rui_M', rating: 1655, games: 210 },
    { name: 'Ana_P', rating: 1640, games: 150 },
  ],
  Rapid: [
    { name: 'Ana_P', rating: 1788, games: 214 },
    { name: 'Inês_C', rating: 1701, games: 187 },
    { name: 'Pedro_S', rating: 1675, games: 201 },
    { name: 'Marta_F', rating: 1650, games: 98 },
    { name: 'Hugo_A', rating: 1634, games: 133 },
    { name: 'Sofia_R', rating: 1622, games: 120 },
    { name: 'Rui_M', rating: 1612, games: 176 },
    { name: 'Tiago_L', rating: 1490, games: 64 },
  ],
  Classical: [
    { name: 'Inês_C', rating: 1722, games: 90 },
    { name: 'Marta_F', rating: 1690, games: 74 },
    { name: 'Rui_M', rating: 1580, games: 40 },
  ],
}

const liveRankings = ref({})
const rankings = computed(() => ({ ...fallbackRankings, ...liveRankings.value }))
const players = computed(() => (rankings.value[mode.value] ?? []).slice(0, 10))
const myName = computed(() => authStore.currentUser?.name ?? 'Rui_M')
const myIndex = computed(() => players.value.findIndex((player) => player.name === myName.value))
const me = computed(() => players.value[myIndex.value])

const formatKeys = {
  Blitz: 'blitz',
  Rapid: 'rapid',
  Classical: 'classical',
}

const loadRankings = async () => {
  await Promise.all(
    Object.entries(formatKeys).map(async ([label, key]) => {
      try {
        const response = await fetch(`${apiBaseURL}/ladder?format=${key}`, {
          headers: { Accept: 'application/json' },
        })

        if (!response.ok) return

        const payload = await response.json()
        const rows = payload.data ?? []

        if (rows.length === 0) return

        liveRankings.value = {
          ...liveRankings.value,
          [label]: rows.map((row) => ({
            name: row.user?.name ?? row.name ?? 'Jogador',
            rating: Number(row.rating) || 0,
            games: Number(row.games_played) || 0,
            provisional: Boolean(row.is_provisional),
          })),
        }
      } catch {
        // Keep the demo data when the API is unavailable.
      }
    }),
  )
}

const tierFor = (rating) => {
  if (rating >= 1800) return 'Diamante'
  if (rating >= 1600) return 'Platina'
  if (rating >= 1400) return 'Ouro'
  if (rating >= 1200) return 'Prata'

  return 'Bronze'
}

const tierClass = (rating) => {
  if (rating >= 1800) return 'bg-[#E7E3FF] text-[#4B3F9E]'
  if (rating >= 1600) return 'bg-[#DFF2F2] text-[#2F6F6F]'
  if (rating >= 1400) return 'bg-[#FBEFC4] text-[#8A6A00]'
  if (rating >= 1200) return 'bg-[#E8ECEF] text-[#5B6770]'

  return 'bg-[#F3E1D3] text-[#8A4B23]'
}

onMounted(loadRankings)
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-5 p-5 sm:p-10">
    <h1 class="text-3xl font-extrabold">Ranking</h1>

    <FilterTabs v-model="mode" :options="modes" />

    <p class="text-sm text-muted-foreground">
      Cada formato tem o seu próprio Elo: Blitz, Rapid e Classical.
    </p>

    <section class="rounded-xl border bg-card p-5">
      <h2 class="mb-2 text-base font-bold">Top 10 · {{ mode }}</h2>

      <p class="mb-3 text-sm text-muted-foreground">
        <span class="font-bold text-foreground">*</span>
        Rating provisório: menos de 10 jogos classificados ou Elo abaixo de 1200.
      </p>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm whitespace-nowrap">
          <thead class="text-muted-foreground">
            <tr>
              <th class="py-2 pr-3">#</th>
              <th class="py-2 pr-3">Jogador</th>
              <th class="py-2 pr-3">Elo</th>
              <th class="py-2 pr-3">Tier</th>
              <th class="py-2">Jogos</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(player, index) in players"
              :key="`${mode}-${player.name}`"
              class="border-t"
              :class="{ 'font-bold': player.name === myName }"
            >
              <td class="py-2.5 pr-3">{{ index + 1 }}.º</td>
              <td class="py-2.5 pr-3">{{ player.name }}</td>
              <td class="py-2.5 pr-3 tabular-nums">
                {{ player.rating }}
                <span
                  v-if="player.provisional"
                  class="ml-1 font-bold text-primary"
                  title="Rating provisório"
                >
                  *
                </span>
              </td>
              <td class="py-2.5 pr-3">
                <span
                  class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                  :class="tierClass(player.rating)"
                >
                  {{ tierFor(player.rating) }}
                </span>
              </td>
              <td class="py-2.5 tabular-nums">{{ player.games }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <p v-if="me" class="text-sm text-muted-foreground">
      A tua posição · {{ myIndex + 1 }}.º · {{ mode }} {{ me.rating }}.
    </p>
  </div>
</template>
