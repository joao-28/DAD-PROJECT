<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import { ArrowRight, Eye, EyeOff, Lock, Mail, User } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()

const isLogin = computed(() => route.name === 'login')

const loginForm = ref({
  email: 'test@example.com',
  password: 'password',
})

const registerForm = ref({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
})

const showLoginPassword = ref(false)
const showRegisterPassword = ref(false)
const showRegisterConfirmation = ref(false)
const submitting = ref(false)
const errorMessage = ref('')

watch(
  () => route.name,
  () => {
    errorMessage.value = ''
  },
)

const apiErrorMessage = (error, fallback) =>
  error?.response?.data?.message ??
  error?.response?.data?.errors?.email?.[0] ??
  error?.response?.data?.errors?.password?.[0] ??
  fallback

const handleLogin = async () => {
  if (submitting.value) return

  errorMessage.value = ''
  submitting.value = true

  try {
    await toast.promise(authStore.login(loginForm.value), {
      loading: 'A entrar...',
      success: (data) => `Sessão iniciada - ${data?.name}`,
      error: (error) => `[API] Login falhou - ${apiErrorMessage(error, 'erro desconhecido')}`,
    })
    router.push('/')
  } catch (error) {
    errorMessage.value = apiErrorMessage(error, 'Não foi possível iniciar sessão.')
  } finally {
    submitting.value = false
  }
}

const handleRegister = async () => {
  if (submitting.value) return

  errorMessage.value = ''

  if (registerForm.value.password !== registerForm.value.password_confirmation) {
    errorMessage.value = 'As palavras-passe não coincidem.'
    toast.error('As palavras-passe não coincidem')
    return
  }

  submitting.value = true

  const payload = {
    name: registerForm.value.name,
    email: registerForm.value.email,
    password: registerForm.value.password,
  }

  try {
    await toast.promise(authStore.register(payload), {
      loading: 'A criar conta...',
      success: (user) => `Conta criada - ${user?.name}`,
      error: (error) => `[API] Registo falhou - ${apiErrorMessage(error, 'erro desconhecido')}`,
    })
    router.push('/')
  } catch (error) {
    errorMessage.value = apiErrorMessage(error, 'Não foi possível criar a conta.')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex min-h-[60vh] items-center justify-center px-4 py-10 sm:px-6">
    <div class="w-full max-w-[420px]">
      <div class="mb-6 text-center">
        <h1 class="text-2xl font-bold tracking-tight">
          {{ isLogin ? 'Bem-vindo de volta' : 'Cria a tua conta' }}
        </h1>
        <p class="mt-1.5 text-sm text-muted-foreground">
          {{
            isLogin
              ? 'Entra para continuares as tuas partidas e acompanhares o teu rating.'
              : 'Regista-te para jogar, competir e gerir a tua carteira.'
          }}
        </p>
      </div>

      <div class="overflow-hidden rounded-xl border bg-card shadow-sm">
        <div role="tablist" aria-label="Autenticação" class="grid grid-cols-2 border-b">
          <RouterLink
            to="/login"
            role="tab"
            :aria-selected="isLogin"
            class="border-b-2 py-3 text-center text-sm font-semibold transition-colors"
            :class="
              isLogin
                ? 'border-primary text-foreground'
                : 'border-transparent text-muted-foreground hover:text-foreground'
            "
          >
            Entrar
          </RouterLink>
          <RouterLink
            to="/register"
            role="tab"
            :aria-selected="!isLogin"
            class="border-b-2 py-3 text-center text-sm font-semibold transition-colors"
            :class="
              !isLogin
                ? 'border-primary text-foreground'
                : 'border-transparent text-muted-foreground hover:text-foreground'
            "
          >
            Registar
          </RouterLink>
        </div>

        <div class="p-6 sm:p-7">
          <div
            v-if="errorMessage"
            role="alert"
            class="mb-5 rounded-md border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-700"
          >
            {{ errorMessage }}
          </div>

          <form v-if="isLogin" class="space-y-4" @submit.prevent="handleLogin">
            <div>
              <label for="login-email" class="mb-1.5 block text-sm font-medium">
                Email
              </label>
              <div class="relative">
                <Mail
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="login-email"
                  v-model="loginForm.email"
                  type="email"
                  autocomplete="email"
                  required
                  placeholder="nome@exemplo.pt"
                  class="h-10 pl-9"
                />
              </div>
            </div>

            <div>
              <label for="login-password" class="mb-1.5 block text-sm font-medium">
                Palavra-passe
              </label>
              <div class="relative">
                <Lock
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="login-password"
                  v-model="loginForm.password"
                  :type="showLoginPassword ? 'text' : 'password'"
                  autocomplete="current-password"
                  required
                  placeholder="••••••••"
                  class="h-10 pl-9 pr-10"
                />
                <button
                  type="button"
                  class="absolute right-2 top-1/2 grid size-7 -translate-y-1/2 place-items-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                  :aria-label="showLoginPassword ? 'Ocultar palavra-passe' : 'Mostrar palavra-passe'"
                  @click="showLoginPassword = !showLoginPassword"
                >
                  <EyeOff v-if="showLoginPassword" class="size-4" />
                  <Eye v-else class="size-4" />
                </button>
              </div>
            </div>

            <Button type="submit" class="mt-2 h-10 w-full" :disabled="submitting">
              {{ submitting ? 'A entrar…' : 'Entrar' }}
              <ArrowRight v-if="!submitting" class="size-4" />
            </Button>
          </form>

          <form v-else class="space-y-4" @submit.prevent="handleRegister">
            <div>
              <label for="register-name" class="mb-1.5 block text-sm font-medium">
                Nome
              </label>
              <div class="relative">
                <User
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="register-name"
                  v-model="registerForm.name"
                  type="text"
                  autocomplete="name"
                  required
                  placeholder="O teu nome"
                  class="h-10 pl-9"
                />
              </div>
            </div>

            <div>
              <label for="register-email" class="mb-1.5 block text-sm font-medium">
                Email
              </label>
              <div class="relative">
                <Mail
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="register-email"
                  v-model="registerForm.email"
                  type="email"
                  autocomplete="email"
                  required
                  placeholder="nome@exemplo.pt"
                  class="h-10 pl-9"
                />
              </div>
            </div>

            <div>
              <label for="register-password" class="mb-1.5 block text-sm font-medium">
                Palavra-passe
              </label>
              <div class="relative">
                <Lock
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="register-password"
                  v-model="registerForm.password"
                  :type="showRegisterPassword ? 'text' : 'password'"
                  autocomplete="new-password"
                  required
                  minlength="8"
                  placeholder="Mínimo 8 caracteres"
                  class="h-10 pl-9 pr-10"
                />
                <button
                  type="button"
                  class="absolute right-2 top-1/2 grid size-7 -translate-y-1/2 place-items-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                  :aria-label="showRegisterPassword ? 'Ocultar palavra-passe' : 'Mostrar palavra-passe'"
                  @click="showRegisterPassword = !showRegisterPassword"
                >
                  <EyeOff v-if="showRegisterPassword" class="size-4" />
                  <Eye v-else class="size-4" />
                </button>
              </div>
            </div>

            <div>
              <label for="register-password-confirmation" class="mb-1.5 block text-sm font-medium">
                Confirmar palavra-passe
              </label>
              <div class="relative">
                <Lock
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="register-password-confirmation"
                  v-model="registerForm.password_confirmation"
                  :type="showRegisterConfirmation ? 'text' : 'password'"
                  autocomplete="new-password"
                  required
                  placeholder="Repete a palavra-passe"
                  class="h-10 pl-9 pr-10"
                />
                <button
                  type="button"
                  class="absolute right-2 top-1/2 grid size-7 -translate-y-1/2 place-items-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                  :aria-label="showRegisterConfirmation ? 'Ocultar palavra-passe' : 'Mostrar palavra-passe'"
                  @click="showRegisterConfirmation = !showRegisterConfirmation"
                >
                  <EyeOff v-if="showRegisterConfirmation" class="size-4" />
                  <Eye v-else class="size-4" />
                </button>
              </div>
            </div>

            <Button type="submit" class="mt-2 h-10 w-full" :disabled="submitting">
              {{ submitting ? 'A criar conta…' : 'Registar' }}
              <ArrowRight v-if="!submitting" class="size-4" />
            </Button>
          </form>
        </div>
      </div>

      <div class="mt-5 flex flex-wrap items-center justify-center gap-2 text-xs text-muted-foreground">
        <span>{{ isLogin ? 'Ainda não tens conta?' : 'Já tens conta?' }}</span>
        <Button as-child size="xs" variant="outline" class="border-foreground/25 px-2.5">
          <RouterLink :to="isLogin ? '/register' : '/login'">
            {{ isLogin ? 'Registar' : 'Entrar' }}
          </RouterLink>
        </Button>
      </div>
    </div>
  </div>
</template>
