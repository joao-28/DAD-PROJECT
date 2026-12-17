<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const wallet = ref(null)
const transactions = ref([])
const settings = ref(null)
const adminWithdrawals = ref([])
const loading = ref(false)
const error = ref(null)
const saving = ref(false)
const reviewingId = ref(null)

const depositForm = reactive({ type: 'MBWAY', reference: '', value: 5 })
const withdrawForm = reactive({ type: 'MBWAY', reference: '', value: 5 })

const types = [
  {
    id: 'MBWAY',
    label: 'MB WAY',
    limit: 5,
    placeholder: '9XXXXXXXX',
    pattern: '9[0-9]{8}',
    hint: '9 dígitos, começando por 9 (ex.: 912345678).',
  },
  {
    id: 'PAYPAL',
    label: 'PayPal',
    limit: 10,
    placeholder: 'email@exemplo.pt',
    pattern: '[^@\\s]+@[^@\\s]+\\.[^@\\s]+',
    hint: 'Email da conta PayPal.',
  },
  {
    id: 'IBAN',
    label: 'IBAN',
    limit: 50,
    placeholder: 'PT50...',
    pattern: '[A-Z]{2}[0-9]{23}',
    hint: '2 letras + 23 dígitos, sem espaços.',
  },
  {
    id: 'MB',
    label: 'Multibanco',
    limit: 20,
    placeholder: '12345-123456789',
    pattern: '[0-9]{5}-[0-9]{9}',
    hint: 'Entidade com 5 dígitos e referência com 9 (ex.: 12345-123456789).',
  },
  {
    id: 'VISA',
    label: 'Visa',
    limit: 30,
    placeholder: '4XXXXXXXXXXXXXXX',
    pattern: '4[0-9]{15}',
    hint: '16 dígitos, começando por 4.',
  },
]

const typeMeta = (type) => types.find((item) => item.id === type) ?? types[0]

const rate = computed(() => settings.value?.eur_to_coins_rate ?? 100)
const feePercent = computed(() => settings.value?.payment_fee_percent ?? 0)
const minWithdrawCoins = computed(() => settings.value?.min_withdraw_coins ?? 0)
const currency = computed(() => settings.value?.currency_name ?? 'Dama')

const balance = computed(() => wallet.value?.balance ?? 0)
const balanceInEur = computed(() => (balance.value / rate.value).toFixed(2))
const isAdmin = computed(() => authStore.isAdmin)

const limitFor = (type) => types.find((item) => item.id === type)?.limit ?? 10

const coinsForDeposit = computed(() =>
  Math.floor(
    Number(depositForm.value || 0) * rate.value * (1 - feePercent.value / 100),
  ),
)

const coinsForWithdraw = computed(() =>
  Math.floor(Number(withdrawForm.value || 0) * rate.value),
)

const payoutForWithdraw = computed(() =>
  Math.floor(Number(withdrawForm.value || 0) * (1 - feePercent.value / 100)),
)

const errorMessage = (exception, fallback) => {
  const errors = exception?.response?.data?.errors
  const first = errors ? Object.values(errors).flat()[0] : null

  return first ?? exception?.response?.data?.message ?? fallback
}

const syncHeaderWallet = () => {
  if (authStore.currentUser && wallet.value) {
    authStore.currentUser.wallet = wallet.value
  }
}

const loadAdmin = async () => {
  if (!isAdmin.value) {
    adminWithdrawals.value = []
    return
  }

  try {
    const response = await axios.get(`${apiBaseURL}/admin/withdrawals`, {
      params: { status: 'pending' },
    })

    adminWithdrawals.value = response.data.data ?? []
  } catch {
    adminWithdrawals.value = []
  }
}

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const [walletResponse, settingsResponse, transactionsResponse] = await Promise.all([
      axios.get(`${apiBaseURL}/wallet`),
      axios.get(`${apiBaseURL}/settings`),
      axios.get(`${apiBaseURL}/wallet/transactions`),
    ])

    wallet.value = walletResponse.data.data ?? walletResponse.data
    settings.value = settingsResponse.data.data ?? settingsResponse.data
    transactions.value = transactionsResponse.data.data ?? []
    syncHeaderWallet()
    await loadAdmin()
  } catch {
    error.value = 'Não foi possível carregar a carteira.'
  } finally {
    loading.value = false
  }
}

const reviewWithdrawal = async (transaction, action) => {
  if (reviewingId.value !== null) return

  reviewingId.value = transaction.id

  try {
    const payload = action === 'reject' ? { reason: 'Rejeitado pelo administrador' } : {}

    await axios.post(`${apiBaseURL}/admin/withdrawals/${transaction.id}/${action}`, payload)
    toast.success(action === 'approve' ? 'Levantamento aprovado.' : 'Levantamento rejeitado.')
    await load()
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível atualizar o pedido.'))
  } finally {
    reviewingId.value = null
  }
}

const submitDeposit = async () => {
  if (saving.value) return

  saving.value = true

  try {
    const response = await axios.post(`${apiBaseURL}/wallet/deposit`, {
      type: depositForm.type,
      reference: depositForm.reference,
      value: Number(depositForm.value),
    })

    wallet.value = response.data.wallet ?? wallet.value
    syncHeaderWallet()
    toast.success('Depósito concluído com sucesso.')
    depositForm.reference = ''
    await load()
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível concluir o depósito.'))
  } finally {
    saving.value = false
  }
}

const submitWithdraw = async () => {
  if (saving.value) return

  saving.value = true

  try {
    const response = await axios.post(`${apiBaseURL}/wallet/withdraw`, {
      type: withdrawForm.type,
      reference: withdrawForm.reference,
      value: Number(withdrawForm.value),
    })

    wallet.value = response.data.wallet ?? wallet.value
    syncHeaderWallet()
    toast.success('Pedido de levantamento registado. Aguarda aprovação.')
    withdrawForm.reference = ''
    await load()
  } catch (exception) {
    toast.error(errorMessage(exception, 'Não foi possível concluir o levantamento.'))
  } finally {
    saving.value = false
  }
}

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value))
}

const typeLabel = (value) => types.find((item) => item.id === value)?.label ?? value ?? '—'

const statusLabel = (status) => {
  const labels = {
    pending: 'Pendente',
    completed: 'Concluída',
    rejected: 'Rejeitada',
    failed: 'Falhada',
  }

  return labels[status] ?? status
}

const transactionLabel = (transaction) => {
  const labels = {
    deposit: 'Depósito',
    withdraw: 'Levantamento',
    entry_fee: 'Taxa de entrada',
    prize: 'Prémio',
    refund: 'Reembolso',
    rake: 'Comissão',
    adjustment: 'Ajuste',
  }

  return labels[transaction.type] ?? transaction.type
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Carteira</h1>
        <p class="mt-2 text-muted-foreground">
          Saldo interno e histórico de transações. Os depósitos e levantamentos
          são processados pelo gateway de pagamentos externo.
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
      <p class="text-lg font-bold">Entra para ver a tua carteira</p>
      <p class="mt-2 text-sm text-muted-foreground">
        A carteira está associada à tua conta.
      </p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <p v-else-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

    <p v-else-if="error" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </p>

    <template v-else>
      <div class="mt-6 rounded-xl border bg-card p-5">
        <p class="text-sm font-semibold text-muted-foreground">Saldo disponível</p>
        <p class="mt-1 text-4xl font-extrabold tabular-nums">
          {{ balance }} <span class="text-lg text-muted-foreground">{{ currency }}</span>
        </p>
        <p class="mt-1 text-sm text-muted-foreground">
          ≈ {{ balanceInEur }} € · 1 € = {{ rate }} {{ currency }}
        </p>
      </div>

      <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border bg-card p-5">
          <h2 class="text-lg font-bold">Depositar</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            O gateway externo processa o pagamento. Recebes {{ coinsForDeposit }}
            {{ currency }} menos {{ feePercent }}% de comissão.
          </p>

          <form class="mt-4 grid gap-3" @submit.prevent="submitDeposit">
            <label class="block">
              <span class="text-sm font-semibold">Método</span>
              <select
                v-model="depositForm.type"
                class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
              >
                <option v-for="item in types" :key="item.id" :value="item.id">
                  {{ item.label }} (até {{ item.limit }} €)
                </option>
              </select>
            </label>

            <label class="block">
              <span class="text-sm font-semibold">Referência</span>
              <input
                v-model="depositForm.reference"
                type="text"
                required
                :pattern="typeMeta(depositForm.type).pattern"
                :title="typeMeta(depositForm.type).hint"
                :placeholder="typeMeta(depositForm.type).placeholder"
                class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
              />
              <span class="mt-1 block text-xs text-muted-foreground">
                {{ typeMeta(depositForm.type).hint }}
              </span>
            </label>

            <label class="block">
              <span class="text-sm font-semibold">Valor (€)</span>
              <input
                v-model.number="depositForm.value"
                type="number"
                min="1"
                :max="limitFor(depositForm.type)"
                required
                class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
              />
            </label>

            <Button type="submit" :disabled="saving">
              {{ saving ? 'A processar…' : 'Depositar' }}
            </Button>
          </form>
        </section>

        <section class="rounded-xl border bg-card p-5">
          <h2 class="text-lg font-bold">Levantar</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            O gateway externo paga {{ payoutForWithdraw }} € após aprovação de um
            administrador, debitando {{ coinsForWithdraw }} {{ currency }}.
            Mínimo {{ minWithdrawCoins }} {{ currency }}.
          </p>

          <form class="mt-4 grid gap-3" @submit.prevent="submitWithdraw">
            <label class="block">
              <span class="text-sm font-semibold">Método</span>
              <select
                v-model="withdrawForm.type"
                class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
              >
                <option v-for="item in types" :key="item.id" :value="item.id">
                  {{ item.label }}
                </option>
              </select>
            </label>

            <label class="block">
              <span class="text-sm font-semibold">Referência</span>
              <input
                v-model="withdrawForm.reference"
                type="text"
                required
                :pattern="typeMeta(withdrawForm.type).pattern"
                :title="typeMeta(withdrawForm.type).hint"
                :placeholder="typeMeta(withdrawForm.type).placeholder"
                class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
              />
              <span class="mt-1 block text-xs text-muted-foreground">
                {{ typeMeta(withdrawForm.type).hint }}
              </span>
            </label>

            <label class="block">
              <span class="text-sm font-semibold">Valor (€)</span>
              <input
                v-model.number="withdrawForm.value"
                type="number"
                min="1"
                :max="limitFor(withdrawForm.type)"
                required
                class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
              />
            </label>

            <Button type="submit" variant="outline" class="border-foreground" :disabled="saving">
              {{ saving ? 'A processar…' : 'Pedir levantamento' }}
            </Button>
          </form>
        </section>
      </div>

      <section v-if="isAdmin" class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Levantamentos pendentes</h2>
        <p class="mt-1 text-sm text-muted-foreground">
          Aprova ou rejeita os pedidos manuais. O saldo só é debitado quando o
          pedido é aprovado.
        </p>

        <p
          v-if="adminWithdrawals.length === 0"
          class="mt-3 rounded-xl border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
        >
          Não há pedidos de levantamento pendentes.
        </p>

        <ul v-else class="mt-3 divide-y">
          <li
            v-for="item in adminWithdrawals"
            :key="item.id"
            class="flex flex-wrap items-center justify-between gap-3 py-3"
          >
            <div class="min-w-0">
              <p class="font-semibold">
                {{ item.user?.name ?? 'Jogador' }}
                <span class="text-sm font-normal text-muted-foreground">
                  {{ item.user?.email }}
                </span>
              </p>
              <p class="text-sm text-muted-foreground">
                {{ item.amount }} {{ currency }} · {{ typeLabel(item.gateway) }} ·
                {{ item.reference }}
              </p>
              <p class="text-xs text-muted-foreground">
                {{ formatDate(item.created_at) }}
              </p>
            </div>

            <div class="flex flex-wrap gap-2">
              <Button
                size="sm"
                :disabled="reviewingId === item.id"
                @click="reviewWithdrawal(item, 'approve')"
              >
                Aprovar
              </Button>
              <Button
                size="sm"
                variant="outline"
                class="border-red-300 text-red-700"
                :disabled="reviewingId === item.id"
                @click="reviewWithdrawal(item, 'reject')"
              >
                Rejeitar
              </Button>
            </div>
          </li>
        </ul>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Transações</h2>

        <p v-if="transactions.length === 0" class="mt-3 text-sm text-muted-foreground">
          Ainda não há transações.
        </p>

        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="text-muted-foreground">
              <tr>
                <th class="py-2 pr-3 font-semibold">Data</th>
                <th class="py-2 pr-3 font-semibold">Tipo</th>
                <th class="py-2 pr-3 font-semibold">Método</th>
                <th class="py-2 pr-3 font-semibold">Valor</th>
                <th class="py-2 pr-3 font-semibold">Saldo</th>
                <th class="py-2 font-semibold">Estado</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="transaction in transactions" :key="transaction.id" class="border-t">
                <td class="py-2 pr-3 text-muted-foreground">
                  {{ formatDate(transaction.created_at) }}
                </td>
                <td class="py-2 pr-3 font-semibold">{{ transactionLabel(transaction) }}</td>
                <td class="py-2 pr-3">{{ typeLabel(transaction.gateway) }}</td>
                <td
                  class="py-2 pr-3 tabular-nums font-semibold"
                  :class="transaction.direction === 'credit' ? 'text-green-700' : 'text-red-700'"
                >
                  {{ transaction.direction === 'credit' ? '+' : '−' }}{{ transaction.amount }}
                </td>
                <td class="py-2 pr-3 tabular-nums">{{ transaction.balance_after }}</td>
                <td class="py-2">{{ statusLabel(transaction.status) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
