<script setup>
import { inject, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { toast } from 'vue-sonner'
import AdminNav from '@/components/AdminNav.vue'
import { Button } from '@/components/ui/button'

const apiBaseURL = inject('apiBaseURL')

const statistics = ref(null)
const transactions = ref([])
const meta = ref(null)
const withdrawals = ref([])
const loading = ref(true)
const loadingLedger = ref(false)
const error = ref(null)
const reviewingId = ref(null)
const page = ref(1)

const filters = reactive({
  type: '',
  status: '',
  direction: '',
  search: '',
  from: '',
  to: '',
})

const number = (value) => Number(value ?? 0).toLocaleString('pt-PT')
const money = (value) => `${number(value)} Ð`
const eur = (value) => `${number(value)} €`

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value))
}

const transactionLabel = (type) => {
  const labels = {
    deposit: 'Depósito',
    withdraw: 'Levantamento',
    entry_fee: 'Taxa de entrada',
    prize: 'Prémio',
    refund: 'Reembolso',
    rake: 'Comissão',
    adjustment: 'Ajuste',
  }

  return labels[type] ?? type ?? '—'
}

const statusLabel = (status) => {
  const labels = {
    pending: 'Pendente',
    completed: 'Concluída',
    rejected: 'Rejeitada',
    failed: 'Falhada',
  }

  return labels[status] ?? status ?? '—'
}

const loadStatistics = async () => {
  try {
    const response = await axios.get(`${apiBaseURL}/admin/statistics`)
    statistics.value = response.data.data ?? response.data
  } catch {
    statistics.value = null
  }
}

const loadTransactions = async (targetPage = page.value) => {
  loadingLedger.value = true

  try {
    const response = await axios.get(`${apiBaseURL}/admin/transactions`, {
      params: {
        page: targetPage,
        type: filters.type || undefined,
        status: filters.status || undefined,
        direction: filters.direction || undefined,
        search: filters.search || undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
      },
    })

    transactions.value = response.data.data ?? []
    meta.value = response.data.meta ?? null
    page.value = targetPage
  } catch {
    error.value = 'Não foi possível carregar o ledger financeiro.'
  } finally {
    loadingLedger.value = false
  }
}

const loadWithdrawals = async () => {
  try {
    const response = await axios.get(`${apiBaseURL}/admin/withdrawals`, {
      params: { status: 'pending' },
    })
    withdrawals.value = response.data.data ?? []
  } catch {
    withdrawals.value = []
  }
}

const load = async () => {
  loading.value = true
  error.value = null

  await Promise.all([loadStatistics(), loadTransactions(page.value), loadWithdrawals()])
  loading.value = false
}

const searchLedger = () => loadTransactions(1)

const clearFilters = () => {
  filters.type = ''
  filters.status = ''
  filters.direction = ''
  filters.search = ''
  filters.from = ''
  filters.to = ''
  loadTransactions(1)
}

const reviewWithdrawal = async (transaction, action) => {
  if (reviewingId.value !== null) return

  reviewingId.value = transaction.id

  try {
    const payload = action === 'reject' ? { reason: 'Rejeitado pelo administrador' } : {}

    await axios.post(
      `${apiBaseURL}/admin/withdrawals/${transaction.id}/${action}`,
      payload,
    )
    toast.success(action === 'approve' ? 'Levantamento aprovado.' : 'Levantamento rejeitado.')
    await Promise.all([loadWithdrawals(), loadTransactions(page.value), loadStatistics()])
  } catch (exception) {
    const errors = exception?.response?.data?.errors
    const first = errors ? Object.values(errors).flat()[0] : null
    toast.error(first ?? exception?.response?.data?.message ?? 'Não foi possível atualizar o pedido.')
  } finally {
    reviewingId.value = null
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Financeiro</h1>
        <p class="mt-2 text-muted-foreground">
          Métricas financeiras, levantamentos pendentes e ledger global de transações.
        </p>
      </div>
      <Button variant="outline" class="border-foreground" :disabled="loading" @click="load">
        Atualizar
      </Button>
    </div>

    <AdminNav class="mt-6" />

    <p v-if="loading" class="mt-6 text-sm text-muted-foreground">A carregar…</p>

    <template v-else>
      <section v-if="statistics" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <article class="rounded-xl border bg-card p-4">
          <p class="text-sm font-semibold text-muted-foreground">Saldo nas carteiras</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">
            {{ money(statistics.finance.total_wallets_balance) }}
          </p>
        </article>
        <article class="rounded-xl border bg-card p-4">
          <p class="text-sm font-semibold text-muted-foreground">Depósitos</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">
            {{ money(statistics.finance.deposits_coins) }}
          </p>
          <p class="text-xs text-muted-foreground">{{ eur(statistics.finance.deposits_eur) }}</p>
        </article>
        <article class="rounded-xl border bg-card p-4">
          <p class="text-sm font-semibold text-muted-foreground">Levantamentos</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">
            {{ money(statistics.finance.withdrawals_coins) }}
          </p>
          <p class="text-xs text-muted-foreground">{{ eur(statistics.finance.withdrawals_eur) }}</p>
        </article>
        <article class="rounded-xl border bg-card p-4">
          <p class="text-sm font-semibold text-muted-foreground">Pendentes</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums">
            {{ number(statistics.finance.pending_withdrawals) }}
          </p>
          <p class="text-xs text-muted-foreground">
            {{ money(statistics.finance.pending_withdrawals_coins) }} a aguardar aprovação
          </p>
        </article>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Levantamentos pendentes</h2>
        <p class="mt-1 text-sm text-muted-foreground">
          A aprovação envia o pagamento para o gateway externo. O saldo só é debitado
          quando a aprovação é concluída.
        </p>

        <p
          v-if="withdrawals.length === 0"
          class="mt-3 rounded-xl border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
        >
          Não há pedidos de levantamento pendentes.
        </p>

        <ul v-else class="mt-3 divide-y">
          <li
            v-for="item in withdrawals"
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
                {{ money(item.amount) }} · {{ item.gateway ?? '—' }} · {{ item.reference ?? '—' }}
                <template v-if="item.metadata?.payout_eur">
                  · pagamento {{ eur(item.metadata.payout_eur) }}
                </template>
              </p>
              <p class="text-xs text-muted-foreground">{{ formatDate(item.created_at) }}</p>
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
                class="border-red-300 text-red-700 hover:bg-red-50"
                :disabled="reviewingId === item.id"
                @click="reviewWithdrawal(item, 'reject')"
              >
                Rejeitar
              </Button>
            </div>
          </li>
        </ul>
      </section>

      <form
        class="mt-6 grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4"
        @submit.prevent="searchLedger"
      >
        <div class="sm:col-span-2">
          <label for="ledger-search" class="block text-sm font-semibold">Pesquisar jogador</label>
          <input
            id="ledger-search"
            v-model="filters.search"
            type="search"
            placeholder="Nome ou email"
            class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          />
        </div>

        <div>
          <label for="ledger-type" class="block text-sm font-semibold">Tipo</label>
          <select
            id="ledger-type"
            v-model="filters.type"
            class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          >
            <option value="">Todos</option>
            <option value="deposit">Depósito</option>
            <option value="withdraw">Levantamento</option>
            <option value="entry_fee">Taxa de entrada</option>
            <option value="prize">Prémio</option>
            <option value="refund">Reembolso</option>
            <option value="rake">Comissão</option>
            <option value="adjustment">Ajuste</option>
          </select>
        </div>

        <div>
          <label for="ledger-status" class="block text-sm font-semibold">Estado</label>
          <select
            id="ledger-status"
            v-model="filters.status"
            class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          >
            <option value="">Todos</option>
            <option value="pending">Pendente</option>
            <option value="completed">Concluída</option>
            <option value="rejected">Rejeitada</option>
            <option value="failed">Falhada</option>
          </select>
        </div>

        <div>
          <label for="ledger-direction" class="block text-sm font-semibold">Direção</label>
          <select
            id="ledger-direction"
            v-model="filters.direction"
            class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          >
            <option value="">Todas</option>
            <option value="credit">Crédito</option>
            <option value="debit">Débito</option>
          </select>
        </div>

        <div>
          <label for="ledger-from" class="block text-sm font-semibold">Desde</label>
          <input
            id="ledger-from"
            v-model="filters.from"
            type="date"
            class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          />
        </div>

        <div>
          <label for="ledger-to" class="block text-sm font-semibold">Até</label>
          <input
            id="ledger-to"
            v-model="filters.to"
            type="date"
            class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          />
        </div>

        <div class="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-4">
          <Button type="submit" :disabled="loadingLedger">Filtrar</Button>
          <Button
            type="button"
            variant="outline"
            class="border-foreground"
            :disabled="loadingLedger"
            @click="clearFilters"
          >
            Limpar filtros
          </Button>
        </div>
      </form>

      <p
        v-if="error"
        role="alert"
        class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
      >
        {{ error }}
      </p>

      <section class="mt-4 overflow-x-auto rounded-xl border bg-card">
        <div class="flex items-center justify-between gap-3 border-b px-4 py-3">
          <h2 class="text-lg font-bold">Ledger global</h2>
          <p class="text-sm text-muted-foreground">
            {{ meta ? `${number(meta.total)} transações` : '' }}
          </p>
        </div>

        <p v-if="loadingLedger" class="px-4 py-6 text-sm text-muted-foreground">A carregar…</p>
        <p
          v-else-if="transactions.length === 0"
          class="px-4 py-8 text-center text-sm text-muted-foreground"
        >
          Nenhuma transação encontrada.
        </p>

        <table v-else class="w-full min-w-[860px] text-left text-sm">
          <thead class="bg-secondary/60 text-muted-foreground">
            <tr>
              <th class="px-4 py-3 font-semibold">Data</th>
              <th class="px-4 py-3 font-semibold">Jogador</th>
              <th class="px-4 py-3 font-semibold">Tipo</th>
              <th class="px-4 py-3 font-semibold">Valor</th>
              <th class="px-4 py-3 font-semibold">Saldo depois</th>
              <th class="px-4 py-3 font-semibold">Estado</th>
              <th class="px-4 py-3 font-semibold">Detalhes</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in transactions" :key="item.id" class="border-t align-top">
              <td class="px-4 py-3 text-muted-foreground">{{ formatDate(item.created_at) }}</td>
              <td class="px-4 py-3">
                <p class="font-semibold">{{ item.user?.name ?? 'Jogador' }}</p>
                <p class="text-xs text-muted-foreground">{{ item.user?.email }}</p>
              </td>
              <td class="px-4 py-3 font-semibold">{{ transactionLabel(item.type) }}</td>
              <td
                class="px-4 py-3 font-semibold tabular-nums"
                :class="item.direction === 'credit' ? 'text-green-700' : 'text-red-700'"
              >
                {{ item.direction === 'credit' ? '+' : '−' }}{{ number(item.amount) }} Ð
              </td>
              <td class="px-4 py-3 tabular-nums">{{ number(item.balance_after) }} Ð</td>
              <td class="px-4 py-3">{{ statusLabel(item.status) }}</td>
              <td class="px-4 py-3 text-xs text-muted-foreground">
                <p v-if="item.gateway">{{ item.gateway }}</p>
                <p v-if="item.reference">{{ item.reference }}</p>
                <p v-if="item.metadata?.eur">
                  {{ eur(item.metadata.eur) }}
                  <template v-if="item.metadata?.payout_eur">
                    → {{ eur(item.metadata.payout_eur) }}
                  </template>
                </p>
                <p v-if="item.description">{{ item.description }}</p>
              </td>
            </tr>
          </tbody>
        </table>
      </section>

      <div
        v-if="meta && meta.last_page > 1"
        class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm"
      >
        <p class="text-muted-foreground">
          Página {{ meta.current_page }} de {{ meta.last_page }}
        </p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            class="border-foreground"
            :disabled="loadingLedger || meta.current_page <= 1"
            @click="loadTransactions(meta.current_page - 1)"
          >
            Anterior
          </Button>
          <Button
            variant="outline"
            class="border-foreground"
            :disabled="loadingLedger || meta.current_page >= meta.last_page"
            @click="loadTransactions(meta.current_page + 1)"
          >
            Seguinte
          </Button>
        </div>
      </div>
    </template>
  </div>
</template>
