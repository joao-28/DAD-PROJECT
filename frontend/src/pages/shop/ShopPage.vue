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

const items = ref([])
const balance = ref(authStore.currentUser?.wallet?.balance ?? 0)
const loading = ref(true)
const error = ref(null)
const buyingId = ref(null)

const sections = [
  {
    type: 'theme',
    title: 'Temas de tabuleiro',
    description: 'Cores das casas e da moldura do tabuleiro.',
  },
  {
    type: 'pieces',
    title: 'Estilos de peças',
    description: 'Acabamento e cores das peças brancas e pretas.',
  },
  {
    type: 'king',
    title: 'Ícones de dama',
    description: 'A coroa que aparece nas peças promovidas a dama.',
  },
]

const itemsFor = (type) => items.value.filter((item) => item.type === type)

const isSelected = (item) => themeStore.selectedFor(item.type)?.key === item.key

const hasSelection = (type) => Boolean(themeStore.selectedFor(type))

const previewColors = ['white', 'black']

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

const load = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${apiBaseURL}/shop`)
    items.value = response.data.data ?? []
  } catch {
    error.value = 'Não foi possível carregar a loja.'
  } finally {
    loading.value = false
  }

  if (authStore.isLoggedIn) {
    try {
      const walletResponse = await axios.get(`${apiBaseURL}/wallet`)
      const wallet = walletResponse.data.data ?? walletResponse.data

      balance.value = wallet?.balance ?? 0

      if (authStore.currentUser) {
        authStore.currentUser.wallet = wallet
      }
    } catch {
      // O saldo em cache continua visível mesmo que a carteira falhe.
    }
  }
}

const applyItem = (item) => {
  themeStore.selectItem(item.type, item)
  toast.success(`${item.name} aplicado.`)
}

const buy = async (item) => {
  if (buyingId.value !== null) return

  buyingId.value = item.id

  try {
    const response = await axios.post(`${apiBaseURL}/shop/${item.id}/purchase`)
    const result = response.data
    const updated = { ...item, ...result.item }

    items.value = items.value.map((entry) =>
      entry.id === item.id ? updated : entry,
    )

    if (result.wallet) {
      balance.value = result.wallet.balance

      if (authStore.currentUser) {
        authStore.currentUser.wallet = result.wallet
      }
    }

    themeStore.selectItem(updated.type, updated)
    toast.success(`${updated.name} desbloqueado e aplicado.`)
  } catch (purchaseError) {
    const data = purchaseError?.response?.data
    const message =
      data?.errors?.balance?.[0] ??
      data?.message ??
      'Não foi possível comprar este item.'

    toast.error(message)
  } finally {
    buyingId.value = null
  }
}

const onAction = (item) => {
  if (item.owned) {
    applyItem(item)
    return
  }

  if (!authStore.isLoggedIn) {
    toast.info('Entra na tua conta para comprar itens na loja.')
    return
  }

  buy(item)
}

const actionLabel = (item) => {
  if (busy(item)) return 'A comprar…'
  if (isSelected(item)) return 'Em uso'
  if (item.owned) return 'Usar'
  if (!authStore.isLoggedIn) return 'Entrar para comprar'

  return `Comprar · ${item.price} Ð`
}

const busy = (item) => buyingId.value === item.id

const canClick = (item) => !isSelected(item) && !busy(item)

const selectedSummary = computed(() => {
  const selected = themeStore.selections
  const names = [selected?.theme?.name, selected?.pieces?.name, selected?.king?.name]
    .filter(Boolean)

  return names.length > 0 ? names.join(' · ') : 'A usar o aspeto predefinido'
})

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-[1200px] px-4 py-8 sm:px-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-3xl font-extrabold">Loja</h1>
        <p class="mt-2 max-w-2xl text-muted-foreground">
          Personaliza o tabuleiro e as peças com itens pré-criados comprados com
          DamaCoins. Para criares um tema com as tuas imagens, usa a área de Temas.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <span
          v-if="authStore.isLoggedIn"
          class="rounded-lg border border-border bg-card px-3 py-2 text-sm font-semibold"
        >
          Saldo: <span class="tabular-nums">{{ balance }} Ð</span>
        </span>
        <Button as-child variant="outline" class="border-foreground">
          <RouterLink to="/themes">Os meus temas</RouterLink>
        </Button>
      </div>
    </div>

    <p class="mt-4 text-sm text-muted-foreground">
      Seleção atual: <span class="font-semibold text-foreground">{{ selectedSummary }}</span>
    </p>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-4 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-4 py-3 text-sm"
    >
      <RouterLink to="/login" class="font-semibold text-primary underline">
        Entra na tua conta
      </RouterLink>
      para comprar itens com DamaCoins. Os itens gratuitos já podem ser usados por
      convidados.
    </div>

    <p v-if="loading" class="mt-8 text-sm text-muted-foreground">A carregar a loja…</p>

    <p v-else-if="error" role="alert" class="mt-8 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </p>

    <template v-else>
      <section v-for="section in sections" :key="section.type" class="mt-8">
        <div class="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h2 class="text-xl font-bold">{{ section.title }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">{{ section.description }}</p>
          </div>

          <Button
            v-if="hasSelection(section.type)"
            size="sm"
            variant="outline"
            class="border-foreground"
            @click="themeStore.clearSelection(section.type)"
          >
            Repor predefinição
          </Button>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <article
            v-for="item in itemsFor(section.type)"
            :key="item.key"
            class="flex flex-col rounded-xl border bg-card p-4"
            :class="isSelected(item) ? 'border-2 border-primary' : 'border-border'"
          >
            <div
              class="flex h-28 items-center justify-center rounded-lg border bg-background/60"
            >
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
                  v-if="isSelected(item)"
                  class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                >
                  Em uso
                </span>
                <span
                  v-else-if="item.owned"
                  class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-semibold text-primary"
                >
                  Grátis
                </span>
              </div>
              <p class="mt-1 text-sm text-muted-foreground">{{ item.description }}</p>
            </div>

            <Button
              class="mt-4 w-full"
              :variant="isSelected(item) ? 'outline' : 'default'"
              :disabled="!canClick(item)"
              @click="onAction(item)"
            >
              {{ actionLabel(item) }}
            </Button>
          </article>
        </div>
      </section>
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
