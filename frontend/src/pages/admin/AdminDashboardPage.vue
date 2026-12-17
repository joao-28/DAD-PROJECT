<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import AdminNav from '@/components/AdminNav.vue'
import { Button } from '@/components/ui/button'

const apiBaseURL = inject('apiBaseURL')

const statistics = ref(null)
const loading = ref(true)
const error = ref(null)

const money = (value) => `${Number(value ?? 0).toLocaleString('pt-PT')} Ð`
const number = (value) => Number(value ?? 0).toLocaleString('pt-PT')
const eur = (value) => `${Number(value ?? 0).toLocaleString('pt-PT')} €`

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

  return labels[status] ?? status
}

const summary = computed(() => statistics.value ?? null)

const load = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/admin/statistics`)
    statistics.value = response.data.data ?? response.data
  } catch {
    error.value = 'Não foi possível carregar as estatísticas.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Administração</h1>
        <p class="mt-2 text-muted-foreground">
          Visão geral da plataforma, jogos, finanças e suporte.
        </p>
      </div>
      <Button variant="outline" class="border-foreground" :disabled="loading" @click="load">
        Atualizar
      </Button>
    </div>

    <AdminNav class="mt-6" />

    <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>
    <p
      v-else-if="error"
      role="alert"
      class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
    >
      {{ error }}
    </p>

    <template v-else-if="summary">
      <section class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <article class="rounded-xl border bg-card p-5">
          <p class="text-sm font-semibold text-muted-foreground">Utilizadores</p>
          <p class="mt-1 text-3xl font-extrabold tabular-nums">{{ number(summary.users.total) }}</p>
          <p class="mt-2 text-xs text-muted-foreground">
            {{ number(summary.users.new_last_7_days) }} novos em 7 dias ·
            {{ number(summary.users.admins) }} admins
          </p>
          <p class="mt-1 text-xs font-semibold text-red-700">
            {{ number(summary.users.banned) }} banidos
          </p>
        </article>

        <article class="rounded-xl border bg-card p-5">
          <p class="text-sm font-semibold text-muted-foreground">Partidas</p>
          <p class="mt-1 text-3xl font-extrabold tabular-nums">{{ number(summary.games.total) }}</p>
          <p class="mt-2 text-xs text-muted-foreground">
            {{ number(summary.games.finished) }} terminadas ·
            {{ number(summary.games.in_progress) }} em curso ·
            {{ number(summary.games.pending) }} pendentes
          </p>
          <p class="mt-1 text-xs text-muted-foreground">
            {{ number(summary.games.ranked) }} ranked · {{ number(summary.games.casual) }} casuais ·
            {{ number(summary.games.tournament) }} torneios
          </p>
        </article>

        <article class="rounded-xl border bg-card p-5">
          <p class="text-sm font-semibold text-muted-foreground">Saldo nas carteiras</p>
          <p class="mt-1 text-3xl font-extrabold tabular-nums">
            {{ number(summary.finance.total_wallets_balance) }}
          </p>
          <p class="mt-2 text-xs text-muted-foreground">
            {{ number(summary.finance.total_transactions) }} transações no ledger
          </p>
          <p class="mt-1 text-xs text-muted-foreground">
            {{ number(summary.finance.pending_withdrawals) }} levantamentos pendentes
            ({{ money(summary.finance.pending_withdrawals_coins) }})
          </p>
        </article>

        <article class="rounded-xl border bg-card p-5">
          <p class="text-sm font-semibold text-muted-foreground">Suporte</p>
          <p class="mt-1 text-3xl font-extrabold tabular-nums">
            {{ number(summary.support.open_bug_reports) }}
          </p>
          <p class="mt-2 text-xs text-muted-foreground">
            relatórios de bugs abertos · {{ number(summary.support.triaged_bug_reports) }} em
            análise
          </p>
          <p class="mt-1 text-xs text-muted-foreground">
            {{ number(summary.support.total_bug_reports) }} no total
          </p>
        </article>
      </section>

      <section class="mt-6 grid gap-4 lg:grid-cols-2">
        <article class="rounded-xl border bg-card p-5">
          <h2 class="text-lg font-bold">Finanças</h2>
          <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
            <div class="rounded-lg bg-secondary/60 p-3">
              <dt class="text-muted-foreground">Depósitos</dt>
              <dd class="mt-1 font-bold tabular-nums">{{ money(summary.finance.deposits_coins) }}</dd>
              <dd class="text-xs text-muted-foreground">{{ eur(summary.finance.deposits_eur) }}</dd>
            </div>
            <div class="rounded-lg bg-secondary/60 p-3">
              <dt class="text-muted-foreground">Levantamentos</dt>
              <dd class="mt-1 font-bold tabular-nums">
                {{ money(summary.finance.withdrawals_coins) }}
              </dd>
              <dd class="text-xs text-muted-foreground">
                {{ eur(summary.finance.withdrawals_eur) }}
              </dd>
            </div>
            <div class="rounded-lg bg-secondary/60 p-3">
              <dt class="text-muted-foreground">Taxas de entrada</dt>
              <dd class="mt-1 font-bold tabular-nums">
                {{ money(summary.finance.entry_fees_coins) }}
              </dd>
            </div>
            <div class="rounded-lg bg-secondary/60 p-3">
              <dt class="text-muted-foreground">Prémios pagos</dt>
              <dd class="mt-1 font-bold tabular-nums">{{ money(summary.finance.prizes_coins) }}</dd>
              <dd class="text-xs text-muted-foreground">
                Reembolsos: {{ money(summary.finance.refunds_coins) }}
              </dd>
            </div>
          </dl>
          <p class="mt-3 text-sm">
            Resultado líquido dos jogos:
            <strong class="tabular-nums">{{ money(summary.finance.game_net_coins) }}</strong>
          </p>
          <Button as-child variant="outline" class="mt-4 border-foreground">
            <RouterLink to="/admin/finance">Abrir ledger financeiro</RouterLink>
          </Button>
        </article>

        <article class="rounded-xl border bg-card p-5">
          <h2 class="text-lg font-bold">Torneios e formatos</h2>
          <dl class="mt-3 space-y-2 text-sm">
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">Torneios no total</dt>
              <dd class="font-semibold tabular-nums">{{ number(summary.tournaments.total) }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">Inscrições abertas</dt>
              <dd class="font-semibold tabular-nums">
                {{ number(summary.tournaments.open_registration) }}
              </dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">A decorrer</dt>
              <dd class="font-semibold tabular-nums">{{ number(summary.tournaments.running) }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-muted-foreground">Terminados</dt>
              <dd class="font-semibold tabular-nums">{{ number(summary.tournaments.finished) }}</dd>
            </div>
          </dl>

          <h3 class="mt-5 text-sm font-bold">Partidas por ritmo</h3>
          <ul class="mt-2 space-y-1 text-sm">
            <li
              v-for="(total, control) in summary.games.by_time_control"
              :key="control"
              class="flex justify-between gap-3"
            >
              <span class="capitalize text-muted-foreground">{{ control }}</span>
              <span class="font-semibold tabular-nums">{{ number(total) }}</span>
            </li>
          </ul>
        </article>
      </section>

      <section class="mt-6 grid gap-4 lg:grid-cols-2">
        <article class="rounded-xl border bg-card p-5">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold">Transações recentes</h2>
            <Button as-child size="xs" variant="outline" class="border-foreground/25 px-2.5">
              <RouterLink to="/admin/finance">Ver todas</RouterLink>
            </Button>
          </div>

          <p
            v-if="summary.recent_transactions.length === 0"
            class="mt-3 text-sm text-muted-foreground"
          >
            Ainda não há transações.
          </p>

          <div v-else class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
              <thead class="text-muted-foreground">
                <tr>
                  <th class="py-2 pr-3 font-semibold">Jogador</th>
                  <th class="py-2 pr-3 font-semibold">Tipo</th>
                  <th class="py-2 pr-3 font-semibold">Valor</th>
                  <th class="py-2 font-semibold">Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in summary.recent_transactions" :key="item.id" class="border-t">
                  <td class="py-2 pr-3">
                    <p class="font-semibold">{{ item.user?.name ?? 'Jogador' }}</p>
                    <p class="text-xs text-muted-foreground">{{ formatDate(item.created_at) }}</p>
                  </td>
                  <td class="py-2 pr-3">{{ transactionLabel(item.type) }}</td>
                  <td
                    class="py-2 pr-3 font-semibold tabular-nums"
                    :class="item.direction === 'credit' ? 'text-green-700' : 'text-red-700'"
                  >
                    {{ item.direction === 'credit' ? '+' : '−' }}{{ number(item.amount) }}
                  </td>
                  <td class="py-2">{{ statusLabel(item.status) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </article>

        <article class="rounded-xl border bg-card p-5">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold">Utilizadores recentes</h2>
            <Button as-child size="xs" variant="outline" class="border-foreground/25 px-2.5">
              <RouterLink to="/admin/users">Gerir utilizadores</RouterLink>
            </Button>
          </div>

          <ul v-if="summary.recent_users.length > 0" class="mt-3 divide-y">
            <li
              v-for="user in summary.recent_users"
              :key="user.id"
              class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
            >
              <div class="min-w-0">
                <p class="font-semibold">{{ user.name }}</p>
                <p class="truncate text-xs text-muted-foreground">{{ user.email }}</p>
              </div>
              <div class="flex items-center gap-2">
                <span
                  v-if="user.is_banned"
                  class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"
                >
                  Banido
                </span>
                <span
                  class="rounded-full px-2 py-0.5 text-xs font-semibold"
                  :class="
                    user.role === 'admin'
                      ? 'bg-secondary text-primary'
                      : 'bg-muted text-muted-foreground'
                  "
                >
                  {{ user.role === 'admin' ? 'Admin' : 'Jogador' }}
                </span>
              </div>
            </li>
          </ul>

          <p v-else class="mt-3 text-sm text-muted-foreground">Ainda não há utilizadores.</p>
        </article>
      </section>
    </template>
  </div>
</template>
