<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  BarChart3,
  ChevronDown,
  Eye,
  Gamepad2,
  History,
  Info,
  LayoutDashboard,
  LifeBuoy,
  Palette,
  Settings,
  Shield,
  ShoppingBag,
  Sparkles,
  Store,
  Swords,
  Trophy,
  User,
  Users,
  Wallet,
} from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import { PLAYER_AVATAR, ADMIN_AVATAR } from '@/lib/avatars'
import logo from '@/assets/checkers-icon.png'

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const playMenu = ref(null)
const accountMenu = ref(null)
const playOpen = ref(false)
const accountOpen = ref(false)

const isAdmin = computed(() => authStore.isAdmin)
const isActualAdmin = computed(() => authStore.isActualAdmin)

const links = computed(() => {
  if (isAdmin.value) {
    return [
      { label: 'Torneios', to: '/tournaments', icon: Trophy },
      { label: 'Administração', to: '/admin', icon: Shield },
    ]
  }

  const items = [
    { label: 'Torneios', to: '/tournaments', icon: Trophy },
    { label: 'Assistir', to: '/watch', icon: Eye },
    { label: 'Loja', to: '/shop', icon: ShoppingBag },
    { label: 'Ranking', to: '/ranking', icon: Trophy },
  ]

  if (authStore.isLoggedIn) {
    items.push({ label: 'Histórico', to: '/history', icon: History })
  }

  return items
})

const accountLinks = computed(() => {
  if (isAdmin.value) {
    return [
      { label: 'Visão geral', to: '/admin', icon: LayoutDashboard },
      { label: 'Utilizadores', to: '/admin/users', icon: Users },
      { label: 'Financeiro', to: '/admin/finance', icon: Wallet },
      { label: 'Definições', to: '/admin/settings', icon: Settings },
      { label: 'Suporte', to: '/admin/support', icon: LifeBuoy },
    ]
  }

  return [
    { label: 'Perfil', to: '/profile', icon: User },
    { label: 'Carteira', to: '/wallet', icon: Wallet },
    { label: 'Temas', to: '/themes', icon: Palette },
    { label: 'Loja', to: '/shop', icon: Store },
    { label: 'Histórico', to: '/history', icon: History },
    { label: 'Estatísticas', to: '/statistics', icon: BarChart3 },
    { label: 'Definições', to: '/settings', icon: Settings },
  ]
})

const playLinks = [
  { label: 'Casual', to: '/play', icon: Users },
  { label: 'Ranked', to: '/game', icon: Swords },
  { label: 'Treino', to: '/training', icon: Sparkles },
]

const isActive = (to) =>
  to === '/' ? route.path === '/' : route.path === to || route.path.startsWith(`${to}/`)

const isPlayActive = () =>
  route.path.startsWith('/game') ||
  route.path === '/play' ||
  route.path === '/training'

const closePlayMenu = () => {
  if (playMenu.value) {
    playMenu.value.open = false
  }

  playOpen.value = false
}

const closeAccountMenu = () => {
  if (accountMenu.value) {
    accountMenu.value.open = false
  }

  accountOpen.value = false
}

const onPlayToggle = () => {
  playOpen.value = playMenu.value?.open ?? false
}

const onAccountToggle = () => {
  accountOpen.value = accountMenu.value?.open ?? false
}

const handleDocumentClick = (event) => {
  if (playMenu.value?.open && !playMenu.value.contains(event.target)) {
    closePlayMenu()
  }

  if (accountMenu.value?.open && !accountMenu.value.contains(event.target)) {
    closeAccountMenu()
  }
}

onMounted(() => document.addEventListener('click', handleDocumentClick))
onUnmounted(() => document.removeEventListener('click', handleDocumentClick))

watch(() => route.fullPath, () => {
  closePlayMenu()
  closeAccountMenu()
})

const handleActAsPlayer = () => {
  closeAccountMenu()
  authStore.actAsPlayer()

  if (route.path.startsWith('/admin')) {
    router.push('/')
  }
}

const handleActAsAdmin = () => {
  closeAccountMenu()
  authStore.actAsAdmin()
  router.push('/admin')
}

const logout = () => {
  closeAccountMenu()
  toast.promise(authStore.logout(), {
    loading: 'A sair...',
    success: 'Sessão terminada',
    error: 'Não foi possível sair',
  })
}
</script>

<template>
  <div class="border-b border-border bg-[#4F7A35]">
    <header
      class="mx-auto flex max-w-[1200px] flex-wrap items-center justify-between gap-x-8 gap-y-4 px-5 py-5 sm:px-10"
    >
      <div class="flex shrink-0 items-center gap-3">
        <RouterLink to="/" class="flex items-center gap-3" aria-label="Página inicial">
          <img
            :src="logo"
            alt=""
            class="h-12 w-12 rounded-full object-cover ring-4 ring-white shadow-sm sm:h-14 sm:w-14"
          />
          <span class="text-2xl font-extrabold tracking-tight text-white">Damas</span>
        </RouterLink>

        <span
          v-if="!authStore.isLoggedIn || isAdmin"
          class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
          :class="isAdmin ? 'bg-red-100 text-red-700' : 'bg-secondary text-primary'"
          :title="isAdmin ? 'Sessão de administrador' : 'A jogar como anónimo'"
        >
          {{ isAdmin ? 'Admin' : 'Guest' }}
        </span>
      </div>

      <nav
        class="order-3 flex w-full flex-wrap justify-center gap-x-1 gap-y-1 text-[15px] sm:order-2 sm:w-auto sm:justify-start"
      >
        <details v-if="!isAdmin" ref="playMenu" class="relative" @toggle="onPlayToggle">
          <summary
            class="flex cursor-pointer list-none items-center gap-1.5 rounded-md px-3 py-1.5 transition-colors [&::-webkit-details-marker]:hidden"
            :class="
              isPlayActive()
                ? 'bg-[#3F6630] font-bold text-white'
                : 'font-semibold text-white hover:bg-[#3F6630]'
            "
          >
            <Gamepad2 class="size-4 shrink-0" aria-hidden="true" />
            Jogar
            <ChevronDown
              class="size-3 transition-transform"
              :class="playOpen ? 'rotate-180' : ''"
              aria-hidden="true"
            />
          </summary>

          <div
            class="absolute left-0 top-full z-50 mt-2 w-48 rounded-lg border border-border bg-card p-1 shadow-lg"
          >
            <RouterLink
              v-for="item in playLinks"
              :key="item.to"
              :to="item.to"
              class="flex items-center gap-2 rounded-md px-3 py-2 text-sm font-semibold text-foreground hover:bg-secondary"
              @click="closePlayMenu"
            >
              <component :is="item.icon" class="size-4 shrink-0 text-primary" aria-hidden="true" />
              {{ item.label }}
            </RouterLink>
          </div>
        </details>

        <RouterLink
          v-for="link in links"
          :key="link.to"
          :to="link.to"
          class="flex items-center gap-1.5 rounded-md px-3 py-1.5 transition-colors"
          :class="
            isActive(link.to)
              ? 'bg-[#3F6630] font-bold text-white'
              : 'font-semibold text-white hover:bg-[#3F6630]'
          "
        >
          <component :is="link.icon" class="size-4 shrink-0" aria-hidden="true" />
          {{ link.label }}
        </RouterLink>
      </nav>

      <div class="order-2 flex items-center gap-3 text-sm sm:order-3">
        <span
          v-if="authStore.isLoggedIn && !isAdmin"
          class="inline-flex items-center gap-2 rounded-md border border-white/25 bg-[#3F6630] px-3 py-2 font-normal text-white"
          title="Saldo da carteira"
        >
          <span class="font-bold">Saldo</span>
          <span class="tabular-nums">{{ authStore.currentUser?.wallet?.balance ?? 0 }} Ð</span>
        </span>

        <details v-if="authStore.isLoggedIn" ref="accountMenu" class="relative" @toggle="onAccountToggle">
          <summary
            class="flex cursor-pointer list-none items-center gap-2 rounded-md border border-white/30 bg-[#3F6630] px-3 py-2 font-semibold text-white transition-colors hover:bg-[#355427] [&::-webkit-details-marker]:hidden"
          >
            <img
              :src="authStore.currentUser?.photo_url ?? (isAdmin ? ADMIN_AVATAR : PLAYER_AVATAR)"
              alt=""
              aria-hidden="true"
              class="size-7 shrink-0 rounded-full border border-white/60 object-cover"
            />
            <span class="max-w-40 truncate">{{ authStore.currentUser?.name }}</span>
            <ChevronDown
              class="size-3 transition-transform"
              :class="accountOpen ? 'rotate-180' : ''"
              aria-hidden="true"
            />
          </summary>

          <div
            class="absolute right-0 top-full z-50 mt-2 w-56 rounded-lg border border-border bg-card p-1 shadow-lg"
          >
            <RouterLink
              v-for="item in accountLinks"
              :key="item.to"
              :to="item.to"
              class="flex items-center gap-2 rounded-md px-3 py-2 text-sm font-semibold text-foreground hover:bg-secondary"
              @click="closeAccountMenu"
            >
              <component :is="item.icon" class="size-4 shrink-0 text-primary" aria-hidden="true" />
              {{ item.label }}
            </RouterLink>

            <template v-if="isActualAdmin">
              <div class="my-1 border-t"></div>
              <button
                v-if="isAdmin"
                type="button"
                class="block w-full rounded-md px-3 py-2 text-left text-sm font-semibold text-foreground hover:bg-secondary"
                @click="handleActAsPlayer"
              >
                Agir como jogador
              </button>
              <button
                v-else
                type="button"
                class="block w-full rounded-md px-3 py-2 text-left text-sm font-semibold text-primary hover:bg-secondary"
                @click="handleActAsAdmin"
              >
                Voltar a administração
              </button>
            </template>

            <div class="my-1 border-t"></div>
            <button
              type="button"
              class="block w-full rounded-md px-3 py-2 text-left text-sm font-semibold text-red-700 hover:bg-red-50"
              @click="logout"
            >
              Sair
            </button>
          </div>
        </details>

        <Button v-else as-child variant="outline" class="cursor-pointer">
          <RouterLink to="/login">Entrar</RouterLink>
        </Button>

        <RouterLink
          to="/about"
          class="flex items-center gap-1.5 rounded-md px-3 py-1.5 transition-colors"
          :class="
            isActive('/about')
              ? 'bg-[#3F6630] font-bold text-white'
              : 'font-semibold text-white hover:bg-[#3F6630] hover:text-white'
          "
        >
          <Info class="size-4 shrink-0" aria-hidden="true" />
          Sobre
        </RouterLink>
      </div>
    </header>
  </div>
</template>
