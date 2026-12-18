<script setup>
import { computed, inject, reactive, ref, watch } from 'vue'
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
  format: 'single_elimination',
  time_control: 'blitz',
  max_players: 8,
  entry_fee: 0,
  starts_at: '',
  payout: '70,30',
  duration_minutes: 60,
})

const isArena = computed(() => form.format === 'arena')
const playerOptions = computed(() => (isArena.value ? [4, 8, 16, 32, 64] : [4, 8, 16]))

watch(playerOptions, (options) => {
  if (!options.includes(form.max_players)) form.max_players = options[0]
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
      duration_minutes: form.format === 'arena' ? Number(form.duration_minutes) : null,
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
    <div>
      <Button as-child size="sm" variant="outline" class="border-foreground/25">
        <RouterLink to="/tournaments">← Torneios</RouterLink>
      </Button>
    </div>
    <h1 class="text-3xl font-extrabold">Criar torneio</h1>

    <p v-if="!authStore.isAdmin">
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
        Formato
        <select v-model="form.format">
          <option value="single_elimination">Eliminação direta</option>
          <option value="arena">Arena (por intervalo de tempo)</option>
        </select>
      </label>

      <p
        v-if="isArena"
        class="rounded-lg border border-[#E0C9A0] bg-[#FBF4E6] px-3 py-2 text-xs text-muted-foreground"
      >
        Estilo chess.com: a arena fica aberta durante o intervalo escolhido, os
        jogadores podem entrar a qualquer momento e defrontam adversários com
        pontuação semelhante. Vitória vale 2 pontos, empate 1 e derrota 0.
      </p>

      <label class="field">
        Tempo
        <select v-model="form.time_control">
          <option value="blitz">Blitz</option>
          <option value="rapid">Rápido</option>
          <option value="classical">Clássico</option>
        </select>
      </label>

      <label v-if="isArena" class="field">
        Duração da arena
        <select v-model.number="form.duration_minutes">
          <option :value="30">30 minutos</option>
          <option :value="60">1 hora</option>
          <option :value="90">1 hora e 30 minutos</option>
          <option :value="120">2 horas</option>
          <option :value="180">3 horas</option>
        </select>
      </label>

      <label class="field">
        Jogadores
        <select v-model.number="form.max_players">
          <option v-for="option in playerOptions" :key="option" :value="option">
            {{ option }}
          </option>
        </select>
      </label>

      <label class="field">
        Entrada (Ð)
        <input v-model.number="form.entry_fee" type="number" min="0" step="1" required />
      </label>

      <label class="field">
        {{ isArena ? 'Início agendado' : 'Inscrições até' }}
        <input v-model="form.starts_at" type="datetime-local" required />
      </label>

      <label class="field">
        Prémios
        <select v-model="form.payout">
          <option value="100">Vencedor</option>
          <option value="70,30">Vencedor 70% · Segundo 30%</option>
          <option value="60,25,15">Vencedor 60% · Segundo 25% ·  Terceiro 15%</option>
          <option value="50,30,20">Vencedor 50% · Segundo 30% · Terceiro 20%</option>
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