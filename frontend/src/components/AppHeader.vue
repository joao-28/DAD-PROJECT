<script setup>
import { RouterLink, useRoute } from 'vue-router'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'
import logo from '@/assets/checkers-icon.png'

const authStore = useAuthStore()
const route = useRoute()

const links = [
  { label: 'Jogar', to: '/' },
  { label: 'Torneios', to: '/torneios' },
  { label: 'Assistir', to: '/assistir' },
  { label: 'Ranking', to: '/ranking' },
  { label: 'Carteira', to: '/carteira' },
]

const isActive = (to) =>
  to === '/' ? route.path === '/' : route.path === to || route.path.startsWith(`${to}/`)

const logout = () => {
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
          v-if="!authStore.isLoggedIn"
          class="rounded-full bg-secondary px-2.5 py-0.5 text-xs font-semibold text-primary"
          title="A jogar como anónimo"
        >
          Guest
        </span>
      </div>

      <nav
        class="order-3 flex w-full flex-wrap justify-center gap-x-1 gap-y-1 text-[15px] sm:order-2 sm:w-auto sm:justify-start"
      >
        <RouterLink
          v-for="link in links"
          :key="link.to"
          :to="link.to"
          class="rounded-md px-3 py-1.5 transition-colors"
          :class="
            isActive(link.to)
              ? 'bg-[#3F6630] font-bold text-white'
              : 'font-semibold text-white hover:bg-[#3F6630]'
          "
        >
          {{ link.label }}
        </RouterLink>
      </nav>

      <div class="order-2 flex items-center gap-3 text-sm sm:order-3">
        <template v-if="authStore.isLoggedIn">
          <span
            class="inline-flex items-center gap-2 rounded-md border border-primary/25 bg-secondary px-4 py-2 font-medium text-primary"
          >
            Saldo <b>{{ authStore.currentUser?.wallet?.balance ?? 0 }} Ð</b>
          </span>
          <Button variant="outline" class="cursor-pointer" @click="logout">
            {{ authStore.currentUser?.name }} · Sair
          </Button>
        </template>
        <Button v-else as-child variant="outline" class="cursor-pointer">
          <RouterLink to="/login">Entrar</RouterLink>
        </Button>

        <RouterLink
          to="/about"
          class="rounded-md px-3 py-1.5 transition-colors"
          :class="
            isActive('/about')
              ? 'bg-[#3F6630] font-bold text-white'
              : 'font-semibold text-white hover:bg-[#3F6630] hover:text-white'
          "
        >
          Sobre
        </RouterLink>
      </div>
    </header>
  </div>
</template>
