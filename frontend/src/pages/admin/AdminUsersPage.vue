<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { toast } from 'vue-sonner'
import AdminNav from '@/components/AdminNav.vue'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const users = ref([])
const meta = ref(null)
const loading = ref(true)
const error = ref(null)
const updatingId = ref(null)
const page = ref(1)
const filters = reactive({ search: '', role: '' })

const banTarget = ref(null)
const banReason = ref('')
const banOpen = ref(false)

const currentUserId = computed(() => authStore.currentUser?.id)

const load = async (targetPage = page.value) => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/users`, {
      params: {
        page: targetPage,
        search: filters.search || undefined,
        role: filters.role || undefined,
      },
    })

    users.value = response.data.data ?? []
    meta.value = response.data.meta ?? null
    page.value = targetPage
  } catch {
    error.value = 'Não foi possível carregar os utilizadores.'
  } finally {
    loading.value = false
  }
}

const search = () => load(1)

const clearFilters = () => {
  filters.search = ''
  filters.role = ''
  load(1)
}

const formatDate = (value) => {
  if (!value) return '—'

  return new Intl.DateTimeFormat('pt-PT', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value))
}

const requestBan = (user) => {
  banTarget.value = user
  banReason.value = ''
  banOpen.value = true
}

const cancelBan = () => {
  banOpen.value = false
  banTarget.value = null
  banReason.value = ''
}

const confirmBan = async () => {
  if (!banTarget.value || updatingId.value !== null) return

  const user = banTarget.value
  updatingId.value = user.id

  try {
    await axios.post(`${apiBaseURL}/users/${user.id}/ban`, {
      reason: banReason.value.trim() || null,
    })
    toast.success(`${user.name} foi banido.`)
    cancelBan()
    await load()
  } catch (exception) {
    toast.error(
      exception?.response?.data?.message ?? 'Não foi possível banir o utilizador.',
    )
  } finally {
    updatingId.value = null
  }
}

const unban = async (user) => {
  if (updatingId.value !== null) return

  updatingId.value = user.id

  try {
    await axios.post(`${apiBaseURL}/users/${user.id}/unban`)
    toast.success(`${user.name} foi desbanido.`)
    await load()
  } catch (exception) {
    toast.error(
      exception?.response?.data?.message ?? 'Não foi possível desbanir o utilizador.',
    )
  } finally {
    updatingId.value = null
  }
}

onMounted(() => load(1))
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8">
    <div>
      <h1 class="text-3xl font-extrabold">Utilizadores</h1>
      <p class="mt-2 text-muted-foreground">
        Consulta contas, saldos e aplica ou remove banimentos.
      </p>
    </div>

    <AdminNav class="mt-6" />

    <form
      class="mt-6 flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
      @submit.prevent="search"
    >
      <div class="min-w-56 flex-1">
        <label for="admin-user-search" class="block text-sm font-semibold">Pesquisar</label>
        <input
          id="admin-user-search"
          v-model="filters.search"
          type="search"
          placeholder="Nome ou email"
          class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
        />
      </div>

      <div>
        <label for="admin-user-role" class="block text-sm font-semibold">Papel</label>
        <select
          id="admin-user-role"
          v-model="filters.role"
          class="mt-1 rounded-md border border-border bg-card px-3 py-2 text-sm"
        >
          <option value="">Todos</option>
          <option value="player">Jogador</option>
          <option value="admin">Administrador</option>
        </select>
      </div>

      <Button type="submit">Pesquisar</Button>
      <Button type="button" variant="outline" class="border-foreground" @click="clearFilters">
        Limpar
      </Button>
    </form>

    <p v-if="loading" class="mt-6 text-sm text-muted-foreground">A carregar…</p>
    <p
      v-else-if="error"
      role="alert"
      class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
    >
      {{ error }}
    </p>
    <p
      v-else-if="users.length === 0"
      class="mt-6 rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
    >
      Nenhum utilizador encontrado.
    </p>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border bg-card">
      <table class="w-full min-w-[760px] text-left text-sm">
        <thead class="bg-secondary/60 text-muted-foreground">
          <tr>
            <th class="px-4 py-3 font-semibold">Utilizador</th>
            <th class="px-4 py-3 font-semibold">Papel</th>
            <th class="px-4 py-3 font-semibold">Saldo</th>
            <th class="px-4 py-3 font-semibold">Registo</th>
            <th class="px-4 py-3 font-semibold">Estado</th>
            <th class="px-4 py-3 font-semibold">Ações</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="user in users" :key="user.id" class="border-t align-top">
            <td class="px-4 py-3">
              <div class="flex items-center gap-3">
                <img
                  v-if="user.photo_url"
                  :src="user.photo_url"
                  alt=""
                  class="size-9 shrink-0 rounded-full border object-cover"
                />
                <div class="min-w-0">
                  <p class="font-semibold">{{ user.name }}</p>
                  <p class="text-xs text-muted-foreground">{{ user.email }}</p>
                </div>
              </div>
            </td>
            <td class="px-4 py-3">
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
            </td>
            <td class="px-4 py-3 tabular-nums">{{ user.wallet?.balance ?? 0 }} Ð</td>
            <td class="px-4 py-3 text-muted-foreground">{{ formatDate(user.created_at) }}</td>
            <td class="px-4 py-3">
              <template v-if="user.is_banned">
                <span
                  class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"
                >
                  Banido
                </span>
                <p v-if="user.ban_reason" class="mt-1 max-w-48 text-xs text-muted-foreground">
                  {{ user.ban_reason }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                  {{ formatDate(user.banned_at) }}
                </p>
              </template>
              <span v-else class="text-xs font-semibold text-green-700">Ativo</span>
            </td>
            <td class="px-4 py-3">
              <template v-if="user.id !== currentUserId">
                <Button
                  v-if="user.is_banned"
                  size="sm"
                  variant="outline"
                  class="border-foreground"
                  :disabled="updatingId === user.id"
                  @click="unban(user)"
                >
                  Desbanir
                </Button>
                <Button
                  v-else
                  size="sm"
                  variant="outline"
                  class="border-red-300 text-red-700 hover:bg-red-50"
                  :disabled="updatingId === user.id"
                  @click="requestBan(user)"
                >
                  Banir
                </Button>
              </template>
              <span v-else class="text-xs text-muted-foreground">Conta atual</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div
      v-if="meta && meta.last_page > 1"
      class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm"
    >
      <p class="text-muted-foreground">
        Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} utilizadores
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

    <div
      v-if="banOpen"
      class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4"
      role="dialog"
      aria-modal="true"
      :aria-label="`Banir ${banTarget?.name ?? 'utilizador'}`"
      @click.self="cancelBan"
    >
      <div class="w-full max-w-sm rounded-2xl border bg-card p-5 shadow-xl">
        <h2 class="text-lg font-bold">Banir {{ banTarget?.name ?? 'utilizador' }}?</h2>
        <p class="mt-2 text-sm text-muted-foreground">
          O jogador perde o acesso à conta e todas as sessões ativas são terminadas.
        </p>
        <label for="ban-reason" class="mt-4 block text-sm font-semibold">
          Motivo <span class="font-normal text-muted-foreground">(opcional)</span>
        </label>
        <textarea
          id="ban-reason"
          v-model="banReason"
          rows="3"
          maxlength="500"
          class="mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-sm"
          placeholder="Ex.: Uso de programas externos"
        />
        <p class="mt-1 text-right text-xs text-muted-foreground tabular-nums">
          {{ banReason.length }}/500
        </p>

        <div class="mt-5 flex justify-end gap-2">
          <Button
            variant="outline"
            class="border-foreground"
            :disabled="updatingId !== null"
            @click="cancelBan"
          >
            Cancelar
          </Button>
          <Button
            class="bg-red-600 text-white hover:bg-red-700"
            :disabled="updatingId !== null"
            @click="confirmBan"
          >
            {{ updatingId !== null ? 'A banir…' : 'Confirmar banimento' }}
          </Button>
        </div>
      </div>
    </div>
  </div>
</template>
