<script setup>
import { inject, ref, watch } from 'vue'
import axios from 'axios'
import FilterTabs from '@/components/FilterTabs.vue'
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

const apiBaseURL = inject('apiBaseURL')

// Tab text -> status used by the API
const statuses = {
  'Abertos': 'registration',
  'A decorrer': 'running',
  'Terminados': 'finished',
  'Cancelados': 'cancelled',
}

const tab = ref('Abertos')
const tournaments = ref([])
const loading = ref(false)
const error = ref(null)

const load = async () => {
  const requested = tab.value
  loading.value = true
  error.value = null
  tournaments.value = []

  try {
    const response = await axios.get(`${apiBaseURL}/tournaments`, {
      params: { status: statuses[requested] },
    })
    // Ignore the answer if the user already changed tab
    if (requested !== tab.value) return
    tournaments.value = response.data.data
  } catch {
    if (requested !== tab.value) return
    error.value = 'Não foi possível carregar os torneios.'
  }

  loading.value = false
}

watch(tab, load, { immediate: true })
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-5 p-5 sm:p-10">
    <h1 class="text-3xl font-extrabold">Torneios</h1>

    <Button v-if="authStore.currentUser?.role === 'admin'" as-child class="self-start">
      <RouterLink to="/tournaments/new">Criar torneio</RouterLink>
    </Button>

    <FilterTabs v-model="tab" :options="Object.keys(statuses)" />

    <p v-if="loading">A carregar…</p>
    <p v-else-if="error">{{ error }}</p>
    <p v-else-if="tournaments.length === 0">Não há torneios.</p>

    <RouterLink
      v-for="tournament in tournaments"
      :key="tournament.id"
      :to="`/tournaments/${tournament.id}`"
      class="block rounded-xl border bg-card p-5"
    >
      <h2 class="font-bold">{{ tournament.name }}</h2>
      <p class="text-sm text-muted-foreground">
        {{ tournament.participants_count }}/{{ tournament.max_players }} jogadores ·
        Entrada {{ tournament.entry_fee }} · Bolsa {{ tournament.prize_pool }}
      </p>
    </RouterLink>
  </div>
</template>