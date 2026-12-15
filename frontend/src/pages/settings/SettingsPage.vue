<script setup>
import { RouterLink } from 'vue-router'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import ToggleSwitch from '@/components/ToggleSwitch.vue'
import { useAuthStore } from '@/stores/auth'
import { usePreferencesStore } from '@/stores/preferences'

const authStore = useAuthStore()
const preferencesStore = usePreferencesStore()

const toggleSound = (value) => {
  preferencesStore.setSound(value)
  toast.success(value ? 'Som ativado' : 'Som desativado')
}

const toggleSquareNumbers = (value) => {
  preferencesStore.setSquareNumbers(value)
  toast.success(
    value ? 'Números das casas visíveis' : 'Números das casas ocultos',
  )
}

const logout = () => {
  toast.promise(authStore.logout(), {
    loading: 'A sair...',
    success: 'Sessão terminada',
    error: 'Não foi possível sair',
  })
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-4 py-8">
    <h1 class="text-3xl font-extrabold">Definições</h1>

    <div
      v-if="!authStore.isLoggedIn"
      class="mt-8 rounded-xl border border-[#E0C9A0] bg-[#FBF4E6] px-5 py-8 text-center"
    >
      <p class="text-lg font-bold">Entra para ver as definições</p>
      <Button as-child class="mt-5">
        <RouterLink to="/login">Entrar</RouterLink>
      </Button>
    </div>

    <template v-else>
      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Conta</h2>
        <dl class="mt-3 space-y-2 text-sm">
          <div class="flex justify-between gap-3">
            <dt class="text-muted-foreground">Nome</dt>
            <dd class="font-semibold">{{ authStore.currentUser?.name }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-muted-foreground">Email</dt>
            <dd class="font-semibold">{{ authStore.currentUser?.email }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-muted-foreground">Tipo de conta</dt>
            <dd class="font-semibold capitalize">{{ authStore.currentUser?.role }}</dd>
          </div>
        </dl>

        <Button as-child variant="outline" class="mt-4 border-foreground">
          <RouterLink to="/profile">Editar perfil</RouterLink>
        </Button>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Preferências</h2>

        <div class="mt-3 flex items-center justify-between gap-4">
          <div>
            <p class="font-semibold">Números das casas</p>
            <p class="text-sm text-muted-foreground">
              Mostra a numeração de 1 a 32 no tabuleiro.
            </p>
          </div>
          <ToggleSwitch
            :model-value="preferencesStore.squareNumbers"
            label="Mostrar números das casas"
            @update:model-value="toggleSquareNumbers"
          />
        </div>

        <div class="mt-4 flex items-center justify-between gap-4 border-t pt-4">
          <div>
            <p class="font-semibold">Som do jogo</p>
            <p class="text-sm text-muted-foreground">Guardado neste browser.</p>
          </div>
          <ToggleSwitch
            :model-value="preferencesStore.sound"
            label="Som do jogo"
            @update:model-value="toggleSound"
          />
        </div>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Ajuda</h2>
        <p class="mt-2 text-sm text-muted-foreground">
          Encontraste um erro ou algo que não funciona como esperado? Envia-nos um relatório.
        </p>
        <Button as-child variant="outline" class="mt-4 border-foreground">
          <RouterLink to="/report-bug">Reportar um bug</RouterLink>
        </Button>
      </section>

      <section class="mt-6 rounded-xl border bg-card p-5">
        <h2 class="text-lg font-bold">Sessão</h2>
        <p class="mt-2 text-sm text-muted-foreground">
          Termina a sessão neste browser. Podes voltar a entrar quando quiseres.
        </p>
        <Button class="mt-4 bg-red-600 text-white hover:bg-red-700" @click="logout">
          Sair
        </Button>
      </section>
    </template>
  </div>
</template>
