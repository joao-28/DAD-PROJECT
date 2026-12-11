<script setup>
import { computed, inject, onUnmounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const form = reactive({ name: '', email: '' })
const saving = ref(false)
const uploading = ref(false)
const fileInput = ref(null)
const previewUrl = ref(null)

const formats = [
  { id: 'blitz', label: 'Blitz' },
  { id: 'rapid', label: 'Rapid' },
  { id: 'classical', label: 'Classical' },
]

const user = computed(() => authStore.currentUser)
const ratings = computed(() => user.value?.ratings ?? {})

const initials = computed(() =>
  (user.value?.name ?? '?')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join(''),
)

const displayPhoto = computed(() => previewUrl.value ?? user.value?.photo_url ?? null)

const sync = () => {
  form.name = user.value?.name ?? ''
  form.email = user.value?.email ?? ''
}

watch(user, sync, { immediate: true })

const clearPreview = () => {
  if (previewUrl.value !== null) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = null
  }
}

const uploadPhoto = async (file) => {
  uploading.value = true

  try {
    const payload = new FormData()
    payload.append('photo', file)

    const upload = await axios.post(`${apiBaseURL}/files/userphoto`, payload)
    const photoUrl = upload.data.photo_url

    const response = await axios.patch(`${apiBaseURL}/users/me`, {
      photo_url: photoUrl,
    })

    authStore.currentUser = response.data.data ?? response.data
    clearPreview()
    toast.success('Fotografia atualizada')
  } catch (exception) {
    clearPreview()

    const errors = exception?.response?.data?.errors
    const first = errors ? Object.values(errors).flat()[0] : null

    toast.error(first ?? 'Não foi possível carregar a fotografia')
  } finally {
    uploading.value = false

    if (fileInput.value) {
      fileInput.value.value = ''
    }
  }
}

const onFileChange = (event) => {
  const file = event.target.files?.[0] ?? null

  if (!file) return

  clearPreview()
  previewUrl.value = URL.createObjectURL(file)
  uploadPhoto(file)
}

onUnmounted(clearPreview)

const save = async () => {
  saving.value = true

  try {
    const response = await axios.patch(`${apiBaseURL}/users/me`, {
      name: form.name,
      email: form.email,
    })

    authStore.currentUser = response.data.data ?? response.data
    toast.success('Perfil atualizado')
  } catch {
    toast.error('Não foi possível guardar o perfil')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-8">
    <h1 class="text-3xl font-extrabold">Perfil</h1>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-8 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Entra para ver o teu perfil</p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <template v-else>
      <section class="mt-6 flex flex-wrap items-center gap-5 rounded-xl border bg-card p-5">
        <img
          v-if="displayPhoto"
          :src="displayPhoto"
          :alt="`Fotografia de ${user.name}`"
          class="h-20 w-20 rounded-full border-2 border-[#B9CFA6] object-cover"
          :class="previewUrl ? 'ring-4 ring-primary/30' : ''"
        />
        <span
          v-else
          class="flex h-20 w-20 items-center justify-center rounded-full bg-secondary text-2xl font-extrabold text-primary"
          aria-hidden="true"
        >
          {{ initials }}
        </span>

        <div class="flex-1">
          <h2 class="text-lg font-bold">Fotografia de perfil</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            PNG, JPG, GIF ou WebP até 2 MB. A imagem é guardada no servidor e
            aparece no teu perfil.
          </p>

          <input
            id="profile-photo"
            ref="fileInput"
            type="file"
            accept="image/png,image/jpeg,image/gif,image/webp"
            class="sr-only"
            :disabled="uploading"
            @change="onFileChange"
          />
          <Button
            as-child
            variant="outline"
            class="mt-3 border-foreground"
            :class="uploading ? 'pointer-events-none opacity-60' : ''"
          >
            <label for="profile-photo" class="cursor-pointer">
              {{ uploading ? 'A carregar…' : 'Escolher imagem' }}
            </label>
          </Button>
          <p v-if="previewUrl" class="mt-2 text-xs font-semibold text-primary">
            Pré-visualização — a carregar a nova fotografia…
          </p>
        </div>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Dados da conta</h2>

        <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="save">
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
            <span class="text-sm font-semibold">Email</span>
            <input
              v-model="form.email"
              type="email"
              required
              maxlength="255"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            />
          </label>

          <div class="sm:col-span-2">
            <Button type="submit" :disabled="saving">
              {{ saving ? 'A guardar…' : 'Guardar alterações' }}
            </Button>
          </div>
        </form>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Rating por formato</h2>

        <div class="mt-4 grid gap-3 sm:grid-cols-3">
          <div v-for="item in formats" :key="item.id" class="rounded-lg border bg-background p-4">
            <p class="text-sm font-semibold text-muted-foreground">{{ item.label }}</p>
            <p class="mt-1 text-2xl font-extrabold tabular-nums">
              {{ ratings[item.id]?.rating ?? 1000 }}
            </p>
            <p v-if="ratings[item.id]?.is_provisional" class="text-xs text-primary">
              Provisório
            </p>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>
