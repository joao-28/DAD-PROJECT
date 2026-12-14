<script setup>
import { inject, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()
const router = useRouter()

const form = reactive({
  name: '',
  description: '',
  time_control: 'blitz',
  max_players: 4,
  entry_fee: 0,
  starts_at: '',
  payout: '70,30',
})

const saving = ref(false)
const errors = ref([])

const create = async () => {
  saving.value = true
  errors.value = []

  const { payout, starts_at, ...fields } = form

  try {
    const response = await axios.post(`${apiBaseURL}/tournaments`, {
      ...fields,
      format: 'single_elimination',
      status: 'registration', // open for players straight away
      starts_at: new Date(starts_at).toISOString(),
      payout_scheme: payout.split(',').map(Number), // '70,30' -> [70, 30]
    })
    toast.success('Torneio criado!')
    router.push(`/tournaments/${response.data.data.id}`)
  } catch (exception) {
    const data = exception.response?.data
    errors.value = data?.errors
      ? Object.values(data.errors).flat()
      : [data?.message ?? 'Não foi possível criar o torneio.']
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-xl flex-col gap-5 p-5 sm:p-10">
    <RouterLink to="/tournaments" class="text-sm font-semibold">← Torneios</RouterLink>
    <h1 class="text-3xl font-extrabold">Criar torneio</h1>

    <p v-if="authStore.currentUser?.role !== 'admin'">
      Só os administradores podem criar torneios.
    </p>

    <form v-else class="flex flex-col gap-4 rounded-xl border bg-card p-5" @submit.prevent="create">
      <label class="field">
        Nome
        <input v-model="form.name" required maxlength="120" />
      </label>

      <label class="field">
        Descrição
        <textarea v-model="form.description" rows="3" />
      </label>

      <label class="field">
        Tempo
        <select v-model="form.time_control">
          <option value="blitz">Blitz</option>
          <option value="rapid">Rápido</option>
          <option value="classical">Clássico</option>
        </select>
      </label>

      <label class="field">
        Jogadores
        <select v-model="form.max_players">
          <option :value="4">4</option>
          <option :value="8">8</option>
          <option :value="16">16</option>
        </select>
      </label>

      <label class="field">
        Entrada (Ð)
        <input v-model.number="form.entry_fee" type="number" min="0" step="1" required />
      </label>

      <label class="field">
        Inscrições até
        <input v-model="form.starts_at" type="datetime-local" required />
      </label>

      <label class="field">
        Prémios
        <select v-model="form.payout">
          <option value="100">Vencedor</option>
          <option value="70,30">Vencedor 70% · Segundo 30%</option>
          <option value="60,25,15">Vencedor 60% · Segundo 25% ·  Terceiro 15%</option>
        </select>
      </label>

      <ul v-if="errors.length" class="text-sm font-semibold text-red-600">
        <li v-for="message in errors" :key="message">{{ message }}</li>
      </ul>

      <Button type="submit" size="lg" :disabled="saving">Criar torneio</Button>
    </form>
  </div>
</template>

<style scoped>
.field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 14px;
  font-weight: 600;
}

.field input,
.field select,
.field textarea {
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 10px;
  background: var(--card);
  font-weight: 400;
}
</style>