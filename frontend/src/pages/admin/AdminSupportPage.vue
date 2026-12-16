<script setup>
import { inject, onMounted, ref } from 'vue'
import axios from 'axios'
import { toast } from 'vue-sonner'
import AdminNav from '@/components/AdminNav.vue'
import { Button } from '@/components/ui/button'

const apiBaseURL = inject('apiBaseURL')

const reports = ref([])
const meta = ref(null)
const statusFilter = ref('')
const loading = ref(true)
const error = ref(null)
const updatingId = ref(null)
const page = ref(1)

const statuses = [
  { id: 'open', label: 'Aberto' },
  { id: 'triaged', label: 'Em análise' },
  { id: 'resolved', label: 'Resolvido' },
  { id: 'closed', label: 'Fechado' },
]

const statusLabel = (status) => statuses.find((item) => item.id === status)?.label ?? status

const statusClass = (status) => {
  if (status === 'open') return 'bg-red-100 text-red-700'
  if (status === 'triaged') return 'bg-amber-100 text-amber-800'
  if (status === 'resolved') return 'bg-green-100 text-green-700'

  return 'bg-muted text-muted-foreground'
}

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value))
}

const load = async (targetPage = page.value) => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/admin/bug-reports`, {
      params: {
        page: targetPage,
        status: statusFilter.value || undefined,
      },
    })

    reports.value = response.data.data ?? []
    meta.value = response.data.meta ?? null
    page.value = targetPage
  } catch {
    error.value = 'Não foi possível carregar os relatórios de bugs.'
  } finally {
    loading.value = false
  }
}

const filterByStatus = (value) => {
  statusFilter.value = value
  load(1)
}

const updateStatus = async (report, nextStatus, event) => {
  if (updatingId.value !== null || nextStatus === report.status) return

  updatingId.value = report.id

  try {
    const response = await axios.patch(`${apiBaseURL}/admin/bug-reports/${report.id}`, {
      status: nextStatus,
    })

    const updated = response.data.data ?? response.data
    report.status = updated.status ?? nextStatus
    toast.success('Estado do relatório atualizado.')
  } catch (exception) {
    if (event?.target) {
      event.target.value = report.status
    }

    toast.error(
      exception?.response?.data?.message ?? 'Não foi possível atualizar o relatório.',
    )
  } finally {
    updatingId.value = null
  }
}

onMounted(() => load(1))
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Suporte</h1>
        <p class="mt-2 text-muted-foreground">
          Relatórios de bugs enviados pelos jogadores e estado de resolução.
        </p>
      </div>
      <Button variant="outline" class="border-foreground" :disabled="loading" @click="load()">
        Atualizar
      </Button>
    </div>

    <AdminNav class="mt-6" />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <button
        type="button"
        class="rounded-lg border px-3 py-2 text-sm font-semibold transition-colors"
        :class="
          statusFilter === ''
            ? 'bg-primary text-primary-foreground'
            : 'bg-card hover:bg-secondary'
        "
        @click="filterByStatus('')"
      >
        Todos
      </button>
      <button
        v-for="status in statuses"
        :key="status.id"
        type="button"
        class="rounded-lg border px-3 py-2 text-sm font-semibold transition-colors"
        :class="
          statusFilter === status.id
            ? 'bg-primary text-primary-foreground'
            : 'bg-card hover:bg-secondary'
        "
        @click="filterByStatus(status.id)"
      >
        {{ status.label }}
      </button>
    </div>

    <p v-if="loading" class="mt-6 text-sm text-muted-foreground">A carregar…</p>
    <p
      v-else-if="error"
      role="alert"
      class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
    >
      {{ error }}
    </p>
    <p
      v-else-if="reports.length === 0"
      class="mt-6 rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
    >
      Não há relatórios para mostrar.
    </p>

    <ul v-else class="mt-6 space-y-4">
      <li
        v-for="report in reports"
        :key="report.id"
        class="rounded-xl border bg-card p-5"
      >
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="text-lg font-bold">{{ report.subject }}</h2>
              <span
                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                :class="statusClass(report.status)"
              >
                {{ statusLabel(report.status) }}
              </span>
            </div>
            <p class="mt-1 text-xs text-muted-foreground">
              {{ formatDate(report.created_at) }} ·
              {{ report.user?.name ?? 'Anónimo' }}
              <template v-if="report.email"> · {{ report.email }}</template>
            </p>
            <p v-if="report.page_url" class="mt-1 break-all text-xs text-muted-foreground">
              Página: {{ report.page_url }}
            </p>
          </div>

          <div class="w-full sm:w-auto">
            <label
              :for="`report-status-${report.id}`"
              class="block text-xs font-semibold text-muted-foreground"
            >
              Estado
            </label>
            <select
              :id="`report-status-${report.id}`"
              :value="report.status"
              class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm sm:w-44"
              :disabled="updatingId === report.id"
              @change="updateStatus(report, $event.target.value, $event)"
            >
              <option v-for="status in statuses" :key="status.id" :value="status.id">
                {{ status.label }}
              </option>
            </select>
          </div>
        </div>

        <p class="mt-3 whitespace-pre-wrap text-sm">{{ report.description }}</p>
      </li>
    </ul>

    <div
      v-if="meta && meta.last_page > 1"
      class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm"
    >
      <p class="text-muted-foreground">
        Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} relatórios
      </p>
      <div class="flex gap-2">
        <Button
          variant="outline"
          class="border-foreground"
          :disabled="loading || meta.current_page <= 1"
          @click="load(meta.current_page - 1)"
        >
          Anterior
        </Button>
        <Button
          variant="outline"
          class="border-foreground"
          :disabled="loading || meta.current_page >= meta.last_page"
          @click="load(meta.current_page + 1)"
        >
          Seguinte
        </Button>
      </div>
    </div>
  </div>
</template>
