<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { useThemeStore } from '@/stores/theme'
import { pieceToneStyle } from '@/lib/shop'
import { kingIconFor, pieceAssetFor } from '@/lib/shopAssets'
import crownIcon from '@/assets/king-crown.svg'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()
const themeStore = useThemeStore()

const shopItems = ref([])
const loading = ref(true)
const error = ref(null)

const shopSections = [
  {
    type: 'theme',
    title: 'Temas de tabuleiro',
    description: 'Cores das casas e da moldura do tabuleiro.',
    empty: 'Ainda não tens temas de tabuleiro.',
  },
  {
    type: 'pieces',
    title: 'Estilos de peças',
    description: 'Acabamento e cores das peças brancas e pretas.',
    empty: 'Ainda não tens estilos de peças.',
  },
  {
    type: 'king',
    title: 'Ícones de dama',
    description: 'A coroa que aparece nas peças promovidas a dama.',
    empty: 'Ainda não tens ícones de dama.',
  },
]

const previewColors = ['white', 'black']

const load = async () => {
  if (!authStore.isLoggedIn) return

  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/shop`)
    shopItems.value = (response.data.data ?? []).filter((item) => item.owned)
  } catch {
    error.value = 'Não foi possível carregar os teus temas.'
  } finally {
    loading.value = false
  }
}

const ownedItemsFor = (type) =>
  shopItems.value.filter((item) => item.type === type && item.owned)

const totalOwned = computed(() => shopItems.value.length)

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

const selectedSummary = computed(() => {
  const selected = themeStore.selections
  const names = [selected?.theme?.name, selected?.pieces?.name, selected?.king?.name]
    .filter(Boolean)

  return names.length > 0 ? names.join(' · ') : 'Aspeto predefinido'
})

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-3xl font-extrabold">Os meus temas</h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Os temas, estilos de peças e ícones de dama que compraste ou que já
          tens disponíveis. Aplica-os diretamente aqui.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <Button
          v-if="authStore.isLoggedIn"
          variant="outline"
          class="border-foreground"
          :disabled="loading"
          @click="load"
        >
          Atualizar
        </Button>
        <Button as-child variant="outline" class="border-foreground">
          <RouterLink to="/shop">Ir à loja</RouterLink>
        </Button>
      </div>
    </div>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-8 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Entra para ver os teus temas</p>
      <p class="mt-2 text-sm text-muted-foreground">
        Os itens que compraste ficam guardados na tua conta.
      </p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <template v-else>
      <div
        v-if="!loading && !error"
        class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border bg-card px-4 py-3 text-sm"
      >
        <span class="font-semibold">
          Seleção atual:
          <span class="font-normal text-muted-foreground">{{ selectedSummary }}</span>
        </span>
        <span class="ml-auto rounded-full bg-secondary px-3 py-1 text-xs font-semibold text-primary">
          {{ totalOwned }} {{ totalOwned === 1 ? 'item possuído' : 'itens possuídos' }}
        </span>
      </div>

      <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar…</p>

      <p
        v-else-if="error"
        role="alert"
        class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
      >
        {{ error }}
      </p>

      <template v-else>
        <section v-for="section in shopSections" :key="section.type" class="mt-8">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-xl font-bold">{{ section.title }}</h2>
                <span class="rounded-full bg-secondary px-2.5 py-0.5 text-xs font-semibold text-primary tabular-nums">
                  {{ ownedItemsFor(section.type).length }}
                </span>
              </div>
              <p class="mt-1 text-sm text-muted-foreground">{{ section.description }}</p>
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

          <div
            v-if="ownedItemsFor(section.type).length === 0"
            class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed px-4 py-5 text-sm text-muted-foreground"
          >
            <span>{{ section.empty }} Visita a loja para desbloquear mais opções.</span>
            <Button as-child size="sm" variant="outline" class="border-foreground">
              <RouterLink to="/shop">Ver na loja</RouterLink>
            </Button>
          </div>

          <div v-else class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article
              v-for="item in ownedItemsFor(section.type)"
              :key="item.key"
              class="flex flex-col rounded-xl border bg-card p-4 transition-shadow hover:shadow-sm"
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
                  <h3 class="font-bold">{{ item.name }}</h3>
                  <span
                    v-if="isShopSelected(item)"
                    class="shrink-0 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                  >
                    Em uso
                  </span>
                  <span
                    v-else-if="item.price === 0"
                    class="shrink-0 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                  >
                    Original
                  </span>
                  <span
                    v-else
                    class="shrink-0 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                  >
                    Comprado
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
