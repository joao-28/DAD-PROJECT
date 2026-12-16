<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { toast } from 'vue-sonner'
import AdminNav from '@/components/AdminNav.vue'
import { Button } from '@/components/ui/button'

const apiBaseURL = inject('apiBaseURL')

const form = reactive({
  currency_name: 'Dama',
  eur_to_coins_rate: 100,
  payment_fee_percent: 10,
  tournament_rake_percent: 10,
  ranked_entry_fee: 50,
  min_withdraw_coins: 100,
})

const loading = ref(true)
const saving = ref(false)
const error = ref(null)
const updatedAt = ref(null)

const rankedPrize = computed(() => {
  const fee = Math.max(0, Number(form.ranked_entry_fee) || 0)
  const rake = Math.min(100, Math.max(0, Number(form.tournament_rake_percent) || 0))

  return Math.floor((2 * fee * (100 - rake)) / 100)
})

const coinsPerEuro = computed(() => Math.max(1, Number(form.eur_to_coins_rate) || 0))

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value))
}

const firstError = (exception, fallback) => {
  const errors = exception?.response?.data?.errors
  const first = errors ? Object.values(errors).flat()[0] : null

  return first ?? exception?.response?.data?.message ?? fallback
}

const load = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/settings`)
    const data = response.data.data ?? response.data

    form.currency_name = data.currency_name ?? 'Dama'
    form.eur_to_coins_rate = Number(data.eur_to_coins_rate ?? 100)
    form.payment_fee_percent = Number(data.payment_fee_percent ?? 0)
    form.tournament_rake_percent = Number(data.tournament_rake_percent ?? 0)
    form.ranked_entry_fee = Number(data.ranked_entry_fee ?? 0)
    form.min_withdraw_coins = Number(data.min_withdraw_coins ?? 0)
    updatedAt.value = data.updated_at ?? null
  } catch {
    error.value = 'Não foi possível carregar as definições da plataforma.'
  } finally {
    loading.value = false
  }
}

const save = async () => {
  if (saving.value) return

  saving.value = true

  try {
    const response = await axios.patch(`${apiBaseURL}/settings`, {
      currency_name: form.currency_name.trim(),
      eur_to_coins_rate: Number(form.eur_to_coins_rate),
      payment_fee_percent: Number(form.payment_fee_percent),
      tournament_rake_percent: Number(form.tournament_rake_percent),
      ranked_entry_fee: Number(form.ranked_entry_fee),
      min_withdraw_coins: Number(form.min_withdraw_coins),
    })

    const data = response.data.data ?? response.data
    updatedAt.value = data.updated_at ?? updatedAt.value
    toast.success('Definições guardadas.')
  } catch (exception) {
    toast.error(firstError(exception, 'Não foi possível guardar as definições.'))
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <div>
      <h1 class="text-3xl font-extrabold">Definições da plataforma</h1>
      <p class="mt-2 text-muted-foreground">
        Moeda virtual, comissões, taxa de entrada ranked e limites de levantamento.
      </p>
    </div>

    <AdminNav class="mt-6" />

    <p v-if="loading" class="mt-6 text-sm text-muted-foreground">A carregar…</p>
    <p
      v-else-if="error"
      role="alert"
      class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
    >
      {{ error }}
    </p>

    <form v-else class="mt-6 space-y-6" @submit.prevent="save">
      <section class="rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Moeda e câmbio</h2>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <div>
            <label for="setting-currency" class="block text-sm font-semibold">
              Nome da moeda
            </label>
            <input
              id="setting-currency"
              v-model="form.currency_name"
              type="text"
              required
              maxlength="32"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
            />
          </div>

          <div>
            <label for="setting-rate" class="block text-sm font-semibold">
              Moedas por 1 €
            </label>
            <input
              id="setting-rate"
              v-model.number="form.eur_to_coins_rate"
              type="number"
              required
              min="1"
              max="1000000"
              step="1"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm tabular-nums"
            />
            <p class="mt-1 text-xs text-muted-foreground">
              1 € = {{ coinsPerEuro }} {{ form.currency_name || 'moedas' }}
            </p>
          </div>

          <div>
            <label for="setting-fee" class="block text-sm font-semibold">
              Comissão de pagamentos (%)
            </label>
            <input
              id="setting-fee"
              v-model.number="form.payment_fee_percent"
              type="number"
              required
              min="0"
              max="100"
              step="0.01"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm tabular-nums"
            />
            <p class="mt-1 text-xs text-muted-foreground">
              Aplicada a depósitos e levantamentos processados pelo gateway externo.
            </p>
          </div>

          <div>
            <label for="setting-min-withdraw" class="block text-sm font-semibold">
              Levantamento mínimo (moedas)
            </label>
            <input
              id="setting-min-withdraw"
              v-model.number="form.min_withdraw_coins"
              type="number"
              required
              min="0"
              max="1000000"
              step="1"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm tabular-nums"
            />
          </div>
        </div>
      </section>

      <section class="rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Ranked e torneios</h2>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <div>
            <label for="setting-ranked-fee" class="block text-sm font-semibold">
              Taxa de entrada ranked (moedas)
            </label>
            <input
              id="setting-ranked-fee"
              v-model.number="form.ranked_entry_fee"
              type="number"
              required
              min="0"
              max="1000000"
              step="1"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm tabular-nums"
            />
            <p class="mt-1 text-xs text-muted-foreground">
              Debitada aos dois jogadores quando a partida ranked começa.
            </p>
          </div>

          <div>
            <label for="setting-rake" class="block text-sm font-semibold">
              Comissão da plataforma em torneios/ranked (%)
            </label>
            <input
              id="setting-rake"
              v-model.number="form.tournament_rake_percent"
              type="number"
              required
              min="0"
              max="100"
              step="0.01"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm tabular-nums"
            />
          </div>
        </div>

        <div class="mt-4 rounded-lg border border-[#A9C98A] bg-[#F0F8E8] px-4 py-3 text-sm">
          <p>
            Com a taxa de <strong class="tabular-nums">{{ form.ranked_entry_fee }}</strong> e
            comissão de <strong class="tabular-nums">{{ form.tournament_rake_percent }}%</strong>,
            o vencedor de cada partida ranked recebe
            <strong class="tabular-nums">{{ rankedPrize }} {{ form.currency_name }}</strong>.
          </p>
          <p class="mt-1 text-muted-foreground">
            Em empate ou partida anulada, a taxa é devolvida aos dois jogadores.
          </p>
        </div>
      </section>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted-foreground">
          Última atualização: {{ formatDate(updatedAt) }}
        </p>
        <Button type="submit" size="lg" :disabled="saving">
          {{ saving ? 'A guardar…' : 'Guardar definições' }}
        </Button>
      </div>
    </form>
  </div>
</template>
