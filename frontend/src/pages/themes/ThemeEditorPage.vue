<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { THEME_ROLES, useThemeStore } from '@/stores/theme'

const apiBaseURL = inject('apiBaseURL')
const route = useRoute()
const router = useRouter()
const themeStore = useThemeStore()

const theme = ref(null)
const loading = ref(true)
const error = ref(null)
const saving = ref(false)

const form = reactive({
  name: '',
  description: '',
  visibility: 'private',
})

const selectedFiles = reactive({})

const existingFor = (role) =>
  theme.value?.faces?.find((face) => face.role === role)?.face_image_url ?? null

const onFile = (role, event) => {
  const file = event.target.files?.[0] ?? null

  if (file) {
    selectedFiles[role] = file
  } else {
    delete selectedFiles[role]
  }
}

const load = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/board-themes/${route.params.id}`)
    theme.value = response.data.data ?? response.data
    form.name = theme.value.name ?? ''
    form.description = theme.value.description ?? ''
    form.visibility = theme.value.visibility ?? 'private'
  } catch {
    error.value = 'Não foi possível carregar este tema.'
  } finally {
    loading.value = false
  }
}

const save = async () => {
  if (saving.value) return

  saving.value = true

  try {
    const files = THEME_ROLES.filter((role) => selectedFiles[role.id])

    if (files.length === 0) {
      await axios.patch(`${apiBaseURL}/board-themes/${theme.value.id}`, {
        name: form.name,
        description: form.description || null,
        visibility: form.visibility,
      })
    } else {
      const payload = new FormData()
      payload.append('_method', 'PATCH')
      payload.append('name', form.name)
      payload.append('visibility', form.visibility)

      if (form.description) {
        payload.append('description', form.description)
      }

      files.forEach((role, index) => {
        payload.append(`faces[${index}][role]`, role.id)
        payload.append(`faces[${index}][image]`, selectedFiles[role.id])
      })

      await axios.post(`${apiBaseURL}/board-themes/${theme.value.id}`, payload)
    }

    toast.success('Tema atualizado.')
    router.push('/themes')
  } catch (exception) {
    const errors = exception?.response?.data?.errors
    const first = errors ? Object.values(errors).flat()[0] : null

    toast.error(first ?? 'Não foi possível guardar o tema.')
  } finally {
    saving.value = false
  }
}

const remove = async () => {
  if (!window.confirm(`Eliminar o tema "${theme.value.name}"?`)) return

  try {
    await axios.delete(`${apiBaseURL}/board-themes/${theme.value.id}`)

    if (themeStore.theme?.id === theme.value.id) {
      themeStore.clearTheme()
    }

    toast.success('Tema eliminado.')
    router.push('/themes')
  } catch {
    toast.error('Não foi possível eliminar o tema.')
  }
}

const active = computed(() => themeStore.theme?.id === theme.value?.id)

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Editar tema</h1>
        <p class="mt-2 text-muted-foreground">
          Podes mudar o nome e a visibilidade, ou substituir as imagens.
        </p>
      </div>

      <Button as-child variant="outline" class="border-foreground">
        <RouterLink to="/themes">Voltar aos temas</RouterLink>
      </Button>
    </div>

    <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

    <p v-else-if="error" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </p>

    <form v-else-if="theme" class="mt-6 grid gap-5" @submit.prevent="save">
      <section class="rounded-xl border bg-card p-5">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block">
            <span class="text-sm font-semibold">Nome</span>
            <input
              v-model="form.name"
              type="text"
              required
              maxlength="255"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            />
          </label>

          <label class="block">
            <span class="text-sm font-semibold">Visibilidade</span>
            <select
              v-model="form.visibility"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            >
              <option value="private">Privado</option>
              <option value="public">Público</option>
            </select>
          </label>
        </div>

        <label class="mt-3 block">
          <span class="text-sm font-semibold">Descrição</span>
          <textarea
            v-model="form.description"
            rows="2"
            maxlength="2000"
            class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
          ></textarea>
        </label>
      </section>

      <section class="rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Imagens</h2>
        <p class="mt-1 text-sm text-muted-foreground">
          Substituir imagens remove as antigas do tema. Deixa em branco para
          manter.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <label
            v-for="role in THEME_ROLES"
            :key="role.id"
            class="rounded-lg border border-border bg-background p-3"
          >
            <span class="block text-sm font-semibold">{{ role.label }}</span>
            <img
              v-if="existingFor(role.id)"
              :src="existingFor(role.id)"
              :alt="role.label"
              class="mt-2 h-12 w-12 rounded border object-cover"
            />
            <input
              type="file"
              accept="image/png,image/jpeg,image/gif,image/webp"
              class="mt-2 w-full text-sm"
              @change="onFile(role.id, $event)"
            />
          </label>
        </div>
      </section>

      <div class="flex flex-wrap gap-3">
        <Button type="submit" :disabled="saving || !form.name">
          {{ saving ? 'A guardar…' : 'Guardar alterações' }}
        </Button>
        <Button
          type="button"
          variant="outline"
          class="border-foreground"
          :disabled="active"
          @click="themeStore.setTheme(theme); toast.success('Tema ativo.')"
        >
          {{ active ? 'Tema ativo' : 'Usar este tema' }}
        </Button>
        <Button
          type="button"
          variant="outline"
          class="border-red-300 text-red-700"
          @click="remove"
        >
          Eliminar tema
        </Button>
      </div>
    </form>
  </div>
</template>
