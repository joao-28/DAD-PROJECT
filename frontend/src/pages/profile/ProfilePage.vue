<script setup>
import { computed, inject, onUnmounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { PLAYER_AVATAR, ADMIN_AVATAR } from '@/lib/avatars'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const form = reactive({ name: '', email: '' })
const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})
const saving = ref(false)
const changingPassword = ref(false)
const uploading = ref(false)
const fileInput = ref(null)
const previewUrl = ref(null)

const MAX_PHOTO_BYTES = 2 * 1024 * 1024
const MAX_PHOTO_SOURCE_BYTES = 10 * 1024 * 1024
const MAX_PHOTO_DIMENSION = 1600
const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']

const formats = [
  { id: 'blitz', label: 'Blitz' },
  { id: 'rapid', label: 'Rapid' },
  { id: 'classical', label: 'Classical' },
]

const user = computed(() => authStore.currentUser)
const ratings = computed(() => user.value?.ratings ?? {})

const displayPhoto = computed(
  () =>
    previewUrl.value ??
    user.value?.photo_url ??
    (authStore.isAdmin ? ADMIN_AVATAR : PLAYER_AVATAR),
)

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

const loadImage = (file) =>
  new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const image = new Image()

    image.onload = () => {
      URL.revokeObjectURL(url)
      resolve(image)
    }

    image.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('invalid_image'))
    }

    image.src = url
  })

const canvasToBlob = (canvas, quality) =>
  new Promise((resolve) => {
    canvas.toBlob(resolve, 'image/jpeg', quality)
  })

// Downscale and re-encode in the browser so a large phone photo still fits the
// 2 MB server limit. Animated GIFs are sent untouched to keep the animation.
const preparePhoto = async (file) => {
  const image = await loadImage(file)
  const largestSide = Math.max(image.width, image.height)
  const scale = largestSide > MAX_PHOTO_DIMENSION ? MAX_PHOTO_DIMENSION / largestSide : 1
  const width = Math.max(1, Math.round(image.width * scale))
  const height = Math.max(1, Math.round(image.height * scale))

  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height

  const context = canvas.getContext('2d')

  if (!context) return file

  // JPEG has no alpha channel: paint white first so transparent PNGs do not
  // turn black.
  context.fillStyle = '#ffffff'
  context.fillRect(0, 0, width, height)
  context.imageSmoothingQuality = 'high'
  context.drawImage(image, 0, 0, width, height)

  for (const quality of [0.85, 0.7, 0.6]) {
    const blob = await canvasToBlob(canvas, quality)

    if (blob && blob.size <= MAX_PHOTO_BYTES) {
      const name = file.name.replace(/\.[^.]+$/, '') || 'foto'

      return new File([blob], `${name}.jpg`, {
        type: 'image/jpeg',
        lastModified: Date.now(),
      })
    }
  }

  return null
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
    const status = exception?.response?.status
    const fallback = {
      401: 'A tua sessão expirou. Entra novamente.',
      404: 'O serviço de uploads não está disponível no servidor.',
      413: 'A imagem é demasiado grande.',
      422: 'A imagem não é válida. Usa PNG, JPG, GIF ou WebP até 2 MB.',
    }[status]

    toast.error(first ?? fallback ?? 'Não foi possível carregar a fotografia')
  } finally {
    uploading.value = false

    if (fileInput.value) {
      fileInput.value.value = ''
    }
  }
}

const onFileChange = async (event) => {
  const input = event.target
  const file = input.files?.[0] ?? null

  if (!file) return

  if (!PHOTO_TYPES.includes(file.type)) {
    toast.error('Formato não suportado. Usa PNG, JPG, GIF ou WebP.')
    input.value = ''

    return
  }

  if (file.type === 'image/gif' && file.size > MAX_PHOTO_BYTES) {
    toast.error('O GIF não pode exceder 2 MB. Usa um GIF mais pequeno ou uma imagem JPG/PNG.')
    input.value = ''

    return
  }

  if (file.size > MAX_PHOTO_SOURCE_BYTES) {
    toast.error('A imagem original não pode exceder 10 MB.')
    input.value = ''

    return
  }

  uploading.value = true

  try {
    const prepared = file.type === 'image/gif' ? file : await preparePhoto(file)

    if (!prepared) {
      toast.error('Não foi possível reduzir a imagem para 2 MB. Tenta outra fotografia.')
      input.value = ''

      return
    }

    clearPreview()
    previewUrl.value = URL.createObjectURL(prepared)
    await uploadPhoto(prepared)
  } catch {
    toast.error('Não foi possível ler a imagem. Tenta novamente.')
    input.value = ''
  } finally {
    uploading.value = false
  }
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
  } catch (exception) {
    const errors = exception?.response?.data?.errors
    const first = errors ? Object.values(errors).flat()[0] : null

    toast.error(first ?? 'Não foi possível guardar o perfil')
  } finally {
    saving.value = false
  }
}

const changePassword = async () => {
  if (changingPassword.value) return

  if (passwordForm.password.length < 8) {
    toast.error('A nova palavra-passe deve ter pelo menos 8 caracteres.')

    return
  }

  if (passwordForm.password !== passwordForm.password_confirmation) {
    toast.error('A confirmação da nova palavra-passe não coincide.')

    return
  }

  changingPassword.value = true

  try {
    await axios.patch(`${apiBaseURL}/users/me`, {
      current_password: passwordForm.current_password,
      password: passwordForm.password,
      password_confirmation: passwordForm.password_confirmation,
    })

    passwordForm.current_password = ''
    passwordForm.password = ''
    passwordForm.password_confirmation = ''
    toast.success('Palavra-passe alterada')
  } catch (exception) {
    const errors = exception?.response?.data?.errors
    const first = errors ? Object.values(errors).flat()[0] : null

    toast.error(first ?? 'Não foi possível alterar a palavra-passe')
  } finally {
    changingPassword.value = false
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
          :src="displayPhoto"
          :alt="`Fotografia de ${user?.name ?? 'jogador'}`"
          class="h-20 w-20 rounded-full border-2 border-[#B9CFA6] object-cover"
          :class="previewUrl ? 'ring-4 ring-primary/30' : ''"
        />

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
        <h2 class="text-lg font-bold">Alterar palavra-passe</h2>
        <p class="mt-1 text-sm text-muted-foreground">
          Confirma a palavra-passe atual e escolhe uma nova com pelo menos 8 caracteres.
        </p>

        <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="changePassword">
          <label class="block sm:col-span-2">
            <span class="text-sm font-semibold">Palavra-passe atual</span>
            <input
              v-model="passwordForm.current_password"
              type="password"
              required
              autocomplete="current-password"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            />
          </label>

          <label class="block">
            <span class="text-sm font-semibold">Nova palavra-passe</span>
            <input
              v-model="passwordForm.password"
              type="password"
              required
              minlength="8"
              autocomplete="new-password"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            />
          </label>

          <label class="block">
            <span class="text-sm font-semibold">Confirmar nova palavra-passe</span>
            <input
              v-model="passwordForm.password_confirmation"
              type="password"
              required
              minlength="8"
              autocomplete="new-password"
              class="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
            />
          </label>

          <div class="sm:col-span-2">
            <Button type="submit" variant="outline" class="border-foreground" :disabled="changingPassword">
              {{ changingPassword ? 'A alterar…' : 'Alterar palavra-passe' }}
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
