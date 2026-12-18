<script setup>
import { RouterLink, useRoute } from 'vue-router'

const route = useRoute()

const links = [
  { label: 'Visão geral', to: '/admin' },
  { label: 'Utilizadores', to: '/admin/users' },
  { label: 'Financeiro', to: '/admin/finance' },
  { label: 'Definições', to: '/admin/settings' },
  { label: 'Suporte', to: '/admin/support' },
]

const isActive = (to) =>
  to === '/admin' ? route.path === '/admin' : route.path === to || route.path.startsWith(`${to}/`)
</script>

<template>
  <nav
    class="flex flex-wrap gap-2 rounded-xl border border-[#C9DDB5] bg-[#F0F8E8] p-2"
    aria-label="Navegação de administração"
  >
    <RouterLink
      v-for="link in links"
      :key="link.to"
      :to="link.to"
      class="rounded-lg px-3 py-2 text-sm font-semibold transition-colors"
      :class="
        isActive(link.to)
          ? 'bg-primary text-primary-foreground shadow-sm'
          : 'text-[#2F4A22] hover:bg-white/70'
      "
      :aria-current="isActive(link.to) ? 'page' : undefined"
    >
      {{ link.label }}
    </RouterLink>
  </nav>
</template>
