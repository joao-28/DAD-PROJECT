<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { THEME_ROLES, useThemeStore } from '@/stores/theme'
import { pieceToneStyle } from '@/lib/shop'
import { kingIconFor, pieceAssetFor } from '@/lib/shopAssets'
import crownIcon from '@/assets/king-crown.svg'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()
const themeStore = useThemeStore()

const themes = ref([])
const shopItems = ref([])
const loading = ref(true)
const error = ref(null)
const saving = ref(false)

const form = reactive({
  name: '',
  description: '',
  visibility: 'private',
})

const selectedFiles = reactive({})

const myID = computed(() => String(authStore.currentUser?.id ?? ''))

const isOwner = (theme) => String(theme.user_id) === myID.value

const shopSections = [
  {
    type: 'theme',
    title: 'Temas da loja',
    description: 'Temas de cores desbloqueados na loja.',
  },
  {
    type: 'pieces',
    title: 'Estilos de peças',
    description: 'Estilos de peças desbloqueados na loja.',
  },
  {
    type: 'king',
    title: 'Ícones de dama',
    description: 'Ícones de dama desbloqueados na loja.',
  },
]

const previewColors = ['white', 'black']

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const [themesResponse, shopResponse] = await Promise.all([
      axios.get(`${apiBaseURL}/board-themes`),
      axios.get(`${apiBaseURL}/shop`),
    ])

    themes.value = (themesResponse.data.data ?? []).filter(isOwner)
    shopItems.value = (shopResponse.data.data ?? []).filter((item) => item.owned)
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

const isThemeActive = (theme) => themeStore.theme?.id === theme.id

const isOriginalThemeActive = computed(() => !themeStore.theme)

const useTheme = (theme) => {
  if (isThemeActive(theme)) return

  themeStore.setTheme(theme)
  toast.success(`Tema "${theme.name}" ativo.`)
}

const useOriginalTheme = () => {
  if (isOriginalThemeActive.value) return

  themeStore.clearTheme()
  toast.success('Tema original ativo.')
}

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

const ownedItemsFor = (type) =>
  shopItems.value.filter((item) => item.type === type && item.owned)

const isShopSelected = (item) =>
  themeStore.selectedFor(item.type)?.key === item.key

const hasShopSelection = (type) => Boolean(themeStore.selectedFor(type))

const useShopItem = (item) => {
  if (isShopSelected(item)) return

  themeStore.selectItem(item.type, item)
  toast.success(`${item.name} aplicado.`)
}

const resetShopType = (type) => {
  themeStore.clearSelection(type)
  toast.success('Aspeto predefinido reposto.')
}

const piecePreviewImage = (item, color) => pieceAssetFor(item.config, color)

const piecePreviewStyle = (item, color) =>
  pieceToneStyle(item.config, color) ?? undefined

const kingPreviewImage = (item) => kingIconFor(item.config) ?? crownIcon

const finishClass = (item) => {
  const finish = item.config?.finish

  if (finish === 'glossy') return 'preview-glossy'
  if (finish === 'wood') return 'preview-wood'

  return ''
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Os meus temas</h1>
        <p class="mt-2 text-muted-foreground">
          Personaliza as casas e as peças com imagens tuas. Aqui ficam os teus
          temas personalizados e os estilos, ícones e temas que tens na loja,
          incluindo os originais.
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

      <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

      <p v-else-if="error" role="alert" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
        {{ error }}
      </p>

      <template v-else>
        <section class="mt-8">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h2 class="text-xl font-bold">Temas personalizados</h2>
              <p class="mt-1 text-sm text-muted-foreground">
                Só aparecem os temas que criaste. O tema original usa o aspeto
                predefinido, sem imagens personalizadas.
              </p>
            </div>
          </div>

          <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <article
              class="flex flex-col rounded-xl border bg-card p-4"
              :class="isOriginalThemeActive ? 'border-2 border-primary' : 'border-border'"
            >
              <div class="flex h-28 items-center justify-center rounded-lg border bg-background/60">
                <div class="grid h-20 w-20 grid-cols-2 overflow-hidden rounded-md border-4 border-[#2F4A22]">
                  <span
                    v-for="index in 4"
                    :key="index"
                    :style="{
                      backgroundColor:
                        index === 2 || index === 3 ? '#E8F2D8' : '#5F8F45',
                    }"
                  />
                </div>
              </div>

              <div class="mt-3 flex-1">
                <div class="flex items-start justify-between gap-2">
                  <h3 class="font-bold">Original</h3>
                  <span
                    v-if="isOriginalThemeActive"
                    class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                  >
                    Em uso
                  </span>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                  Aspeto predefinido do tabuleiro e das peças.
                </p>
              </div>

              <Button
                class="mt-4 w-full"
                :variant="isOriginalThemeActive ? 'outline' : 'default'"
                :disabled="isOriginalThemeActive"
                @click="useOriginalTheme"
              >
                {{ isOriginalThemeActive ? 'Em uso' : 'Usar original' }}
              </Button>
            </article>

            <article
              v-for="theme in themes"
              :key="theme.id"
              class="flex flex-col rounded-xl border bg-card p-4"
              :class="isThemeActive(theme) ? 'border-2 border-primary' : 'border-border'"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="truncate font-bold">{{ theme.name }}</p>
                  <p class="text-sm text-muted-foreground">
                    {{ theme.visibility === 'public' ? 'Público' : 'Privado' }}
                    <span v-if="theme.is_global" class="ml-1 text-primary">· Global</span>
                  </p>
                </div>

                <span
                  v-if="isThemeActive(theme)"
                  class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                >
                  Em uso
                </span>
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

              <div class="mt-4 flex flex-wrap gap-2">
                <Button
                  size="sm"
                  class="flex-1"
                  :variant="isThemeActive(theme) ? 'outline' : 'default'"
                  :disabled="isThemeActive(theme)"
                  @click="useTheme(theme)"
                >
                  {{ isThemeActive(theme) ? 'Em uso' : 'Usar' }}
                </Button>
                <Button as-child size="sm" variant="outline" class="border-foreground">
                  <RouterLink :to="`/themes/${theme.id}`">Editar</RouterLink>
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  class="border-red-300 text-red-700"
                  @click="removeTheme(theme)"
                >
                  Eliminar
                </Button>
              </div>
            </article>
          </div>

          <p
            v-if="themes.length === 0"
            class="mt-4 rounded-xl border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
          >
            Ainda não criaste temas personalizados. Cria o primeiro acima.
          </p>
        </section>

        <section class="mt-10">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h2 class="text-xl font-bold">Os meus itens da loja</h2>
              <p class="mt-1 text-sm text-muted-foreground">
                Estilos, ícones e temas que compraste, mais os originais
                gratuitos.
              </p>
            </div>

            <Button as-child variant="outline" class="border-foreground">
              <RouterLink to="/shop">Ir à loja</RouterLink>
            </Button>
          </div>

          <div v-for="section in shopSections" :key="section.type" class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 class="text-base font-bold">{{ section.title }}</h3>
                <p class="text-sm text-muted-foreground">{{ section.description }}</p>
              </div>

              <Button
                v-if="hasShopSelection(section.type)"
                size="sm"
                variant="outline"
                class="border-foreground"
                @click="resetShopType(section.type)"
              >
                Repor predefinição
              </Button>
            </div>

            <p
              v-if="ownedItemsFor(section.type).length === 0"
              class="mt-3 rounded-xl border border-dashed px-4 py-5 text-sm text-muted-foreground"
            >
              Ainda não tens itens desta categoria.
            </p>

            <div v-else class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <article
                v-for="item in ownedItemsFor(section.type)"
                :key="item.key"
                class="flex flex-col rounded-xl border bg-card p-4"
                :class="isShopSelected(item) ? 'border-2 border-primary' : 'border-border'"
              >
                <div class="flex h-28 items-center justify-center rounded-lg border bg-background/60">
                  <div
                    v-if="item.type === 'theme'"
                    class="grid h-20 w-20 grid-cols-2 overflow-hidden rounded-md border-4"
                    :style="{ borderColor: item.config?.frame ?? '#2F4A22' }"
                  >
                    <span
                      v-for="index in 4"
                      :key="index"
                      :style="{
                        backgroundColor:
                          index === 2 || index === 3
                            ? item.config?.light_square ?? '#E8F2D8'
                            : item.config?.dark_square ?? '#5F8F45',
                      }"
                    />
                  </div>

                  <div
                    v-else-if="item.type === 'pieces'"
                    class="flex items-center justify-center gap-3"
                  >
                    <template v-for="color in previewColors" :key="color">
                      <img
                        v-if="piecePreviewImage(item, color)"
                        :src="piecePreviewImage(item, color)"
                        alt=""
                        class="size-14 object-contain drop-shadow"
                      />
                      <span
                        v-else
                        class="piece-preview size-11 rounded-full border-[3px] shadow"
                        :class="finishClass(item)"
                        :style="piecePreviewStyle(item, color)"
                      />
                    </template>
                  </div>

                  <span
                    v-else
                    class="grid size-20 place-items-center rounded-md"
                    :style="{
                      background:
                        'linear-gradient(135deg, #E8F2D8 0 50%, #5F8F45 50% 100%)',
                    }"
                  >
                    <img
                      :src="kingPreviewImage(item)"
                      alt=""
                      class="size-12 object-contain drop-shadow"
                    />
                  </span>
                </div>

                <div class="mt-3 flex-1">
                  <div class="flex items-start justify-between gap-2">
                    <h4 class="font-bold">{{ item.name }}</h4>
                    <span
                      v-if="isShopSelected(item)"
                      class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                    >
                      Em uso
                    </span>
                    <span
                      v-else-if="item.price === 0"
                      class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                    >
                      Original
                    </span>
                  </div>
                  <p class="mt-1 text-sm text-muted-foreground">{{ item.description }}</p>
                </div>

                <Button
                  class="mt-4 w-full"
                  :variant="isShopSelected(item) ? 'outline' : 'default'"
                  :disabled="isShopSelected(item)"
                  @click="useShopItem(item)"
                >
                  {{ isShopSelected(item) ? 'Em uso' : 'Usar' }}
                </Button>
              </article>
            </div>
          </div>
        </section>
      </template>
    </template>
  </div>
</template>

<style scoped>
.preview-glossy {
  background-image:
    radial-gradient(circle at 32% 26%, rgb(255 255 255 / 55%), transparent 42%),
    linear-gradient(145deg, rgb(255 255 255 / 22%), rgb(0 0 0 / 18%));
}

.preview-wood {
  background-image: repeating-linear-gradient(
    90deg,
    rgb(0 0 0 / 8%) 0 2px,
    transparent 2px 7px
  );
}
</style>
