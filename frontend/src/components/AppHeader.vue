<script setup>
import { RouterLink } from 'vue-router'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

const links = [
  { label: 'Jogar', to: '/' },
  { label: 'Torneios', to: '/torneios' },
  { label: 'Assistir', to: '/assistir' },
  { label: 'Ranking', to: '/ranking' },
  { label: 'Carteira', to: '/carteira' },
]

const logout = () => {
  toast.promise(authStore.logout(), {
    loading: 'A sair...',
    success: 'Sessão terminada',
    error: 'Não foi possível sair',
  })
}
</script>

<template>
  <header class="flex flex-wrap items-center justify-between gap-3 border-b px-10 py-3.5">
    <RouterLink to="/" class="text-xl font-extrabold">
      Damas<span class="text-[#B8740A]">.</span>PT
    </RouterLink>

    <nav class="flex flex-wrap gap-7 text-[15px]">
      <RouterLink
        v-for="link in links"
        :key="link.to"
        :to="link.to"
        class="text-muted-foreground hover:text-foreground"
        exact-active-class="font-bold !text-foreground"
      >
        {{ link.label }}
      </RouterLink>
    </nav>

    <div class="flex items-center gap-4 text-sm">
      <template v-if="authStore.isLoggedIn">
        <span class="text-muted-foreground">Saldo <b class="text-foreground">120 DC</b></span>
        <Button variant="outline" @click="logout">
          {{ authStore.currentUser?.name }} · Sair
        </Button>
      </template>
      <Button v-else as-child variant="outline">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>
  </header>
</template>