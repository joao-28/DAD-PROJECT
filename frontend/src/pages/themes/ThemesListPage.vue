<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { THEME_ROLES, useThemeStore } from '@/stores/theme'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()
const themeStore = useThemeStore()
const router = useRouter()

const themes = ref([])
const loading = ref(false)
const error = ref(null)
const saving = ref(false)

const form = reactive({
  name: '',
  description: '',
  visibility: 'private',
})

const selectedFiles = reactive({})

const myID = computed(() => String(authStore.currentUser?.id ?? ''))

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/board-themes`)
    themes.value = response.data.data ?? []
  } catch {
    error.value = 'Não foi possível carregar os temas.'
  } finally {
    loading.value = false
  }
}

const onFile = (role, event) => {
  const file = event.target.files?.[0] ?? null

  if (file) {
    selectedFiles[role] = file
  } else {
    delete selectedFiles[role]
  }
}

const resetForm = () => {
  form.name = ''
  form.description = ''
  form.visibility = 'private'

  for (const role of THEME_ROLES) {
    delete selectedFiles[role.id]
  }
}

const createTheme = async () => {
  if (saving.value) return

  saving.value = true

  try {
    const payload = new FormData()
    payload.append('name', form.name)
    payload.append('visibility', form.visibility)

    if (form.description) {
      payload.append('description', form.description)
    }

    let index = 0

    for (const role of THEME_ROLES) {
      const file = selectedFiles[role.id]

      if (!file) continue

      payload.append(`faces[${index}][role]`, role.id)
      payload.append(`faces[${index}][image]`, file)
      index++
    }

    await axios.post(`${apiBaseURL}/board-themes`, payload)

    toast.success('Tema criado.')
    resetForm()
    await load()
  } catch (exception) {
    const errors = exception?.response?.data?.errors
    const first = errors ? Object.values(errors).flat()[0] : null

    toast.error(first ?? 'Não foi possível criar o tema.')
  } finally {
    saving.value = false
  }
}

const useTheme = (theme) => {
  themeStore.setTheme(theme)
  toast.success(`Tema "${theme.name}" ativo.`)
  router.push('/training')
}

const isOwner = (theme) => String(theme.user_id) === myID.value

const removeTheme = async (theme) => {
  if (!window.confirm(`Eliminar o tema "${theme.name}"?`)) return

  try {
    await axios.delete(`${apiBaseURL}/board-themes/${theme.id}`)

    if (themeStore.theme?.id === theme.id) {
      themeStore.clearTheme()
    }

    toast.success('Tema eliminado.')
    await load()
  } catch {
    toast.error('Não foi possível eliminar o tema.')
  }
}

const previewFor = (theme, role) =>
  theme.faces?.find((face) => face.role === role)?.face_image_url ?? null

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Temas de tabuleiro</h1>
        <p class="mt-2 text-muted-foreground">
          Personaliza as casas e as peças com imagens tuas. O tema fica guardado
          neste browser e aplica-se ao treino e às partidas online.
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
      <p class="text-lg font-bold">Entra para gerir os teus temas</p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <template v-else>
      <section class="mt-8 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Criar tema</h2>
        <p class="mt-1 text-sm text-muted-foreground">
          Cada imagem deve ser um PNG/JPG/GIF até 2 MB. Podes enviar só as que
          quiseres; as restantes mantêm o aspeto por omissão.
        </p>

        <form class="mt-4 grid gap-4" @submit.prevent="createTheme">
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

          <label class="block">
            <span class="text-sm font-semibold">Descrição</span>
            <textarea
              v-model="form.description"
              rows="2"
              maxlength="2000"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            ></textarea>
          </label>

          <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <label
              v-for="role in THEME_ROLES"
              :key="role.id"
              class="rounded-lg border border-border bg-background p-3"
            >
              <span class="block text-sm font-semibold">{{ role.label }}</span>
              <input
                type="file"
                accept="image/png,image/jpeg,image/gif,image/webp"
                class="mt-2 w-full text-sm"
                @change="onFile(role.id, $event)"
              />
            </label>
          </div>

          <div>
            <Button type="submit" :disabled="saving || !form.name">
              {{ saving ? 'A criar…' : 'Criar tema' }}
            </Button>
          </div>
        </form>
      </section>

      <section class="mt-8">
        <h2 class="text-lg font-bold">Os meus temas e temas públicos</h2>

        <p v-if="loading" class="mt-4 text-sm text-muted-foreground">A carregar…</p>

        <p v-else-if="error" class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
          {{ error }}
        </p>

        <p
          v-else-if="themes.length === 0"
          class="mt-4 rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
        >
          Ainda não há temas. Cria o primeiro acima.
        </p>

        <ul v-else class="mt-4 grid gap-4 sm:grid-cols-2">
          <li v-for="theme in themes" :key="theme.id" class="rounded-xl border bg-card p-4">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="truncate font-bold">{{ theme.name }}</p>
                <p class="text-sm text-muted-foreground">
                  {{ theme.owner?.name ?? '—' }} ·
                  {{ theme.visibility === 'public' ? 'Público' : 'Privado' }}
                  <span v-if="theme.is_global" class="ml-1 text-primary">· Global</span>
                </p>
              </div>

              <div class="flex flex-wrap gap-2">
                <Button size="sm" variant="outline" @click="useTheme(theme)">Usar</Button>
                <Button v-if="isOwner(theme)" as-child size="sm" variant="outline">
                  <RouterLink :to="`/themes/${theme.id}`">Editar</RouterLink>
                </Button>
                <Button
                  v-if="isOwner(theme)"
                  size="sm"
                  variant="outline"
                  class="border-red-300 text-red-700"
                  @click="removeTheme(theme)"
                >
                  Eliminar
                </Button>
              </div>
            </div>

            <p v-if="theme.description" class="mt-2 text-sm text-muted-foreground">
              {{ theme.description }}
            </p>

            <div v-if="theme.faces?.length" class="mt-3 flex flex-wrap gap-2">
              <img
                v-for="face in theme.faces"
                :key="face.id"
                :src="face.face_image_url"
                :alt="face.role ?? 'Imagem do tema'"
                class="h-12 w-12 rounded border object-cover"
              />
            </div>
            <p v-else class="mt-3 text-xs text-muted-foreground">
              Tema sem imagens: usa as cores por omissão.
            </p>

            <div class="mt-3 flex items-center gap-2 text-xs text-muted-foreground">
              <span
                v-for="role in ['light_square', 'dark_square', 'white_piece', 'black_piece']"
                :key="role"
                class="inline-flex items-center gap-1"
              >
                <span
                  class="inline-block h-3 w-3 rounded-sm border"
                  :style="
                    previewFor(theme, role)
                      ? { backgroundImage: `url(${previewFor(theme, role)})`, backgroundSize: 'cover' }
                      : {}
                  "
                ></span>
              </span>
              <span>{{ theme.faces_count ?? theme.faces?.length ?? 0 }} imagens</span>
            </div>
          </li>
        </ul>
      </section>

      <div class="mt-8 rounded-xl border bg-card p-4 text-sm">
        <span class="font-semibold">Tema ativo:</span>
        {{ themeStore.theme?.name ?? 'Nenhum (cores por omissão)' }}
        <Button
          v-if="themeStore.theme"
          size="sm"
          variant="outline"
          class="ml-3 border-foreground"
          @click="themeStore.clearTheme()"
        >
          Remover tema
        </Button>
      </div>
    </template>
  </div>
</template>
