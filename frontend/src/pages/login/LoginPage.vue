<template>
    <div class="flex min-h-screen items-center justify-center bg-background px-4 py-12 sm:px-6 lg:px-8">
        <div class="w-full max-w-md space-y-8">
            <div>
                <h2 class="mt-6 text-center text-3xl font-bold tracking-tight text-foreground">
                    Entrar na tua conta
                </h2>
                <p class="mt-2 text-center text-sm text-muted-foreground">
                    Introduz as tuas credenciais para acederes à conta.
                </p>
            </div>

            <form class="mt-8 space-y-6" @submit.prevent="handleSubmit">
                <div class="space-y-4 rounded-md shadow-sm">
                    <div>
                        <label for="email" class="block text-sm font-medium text-foreground mb-1">
                            Email
                        </label>
                        <Input id="email" v-model="formData.email" type="email" autocomplete="email" required
                            placeholder="you@example.com" />
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-foreground mb-1">
                            Palavra-passe
                        </label>
                        <Input id="password" v-model="formData.password" type="password" autocomplete="current-password"
                            required placeholder="••••••••" />
                    </div>
                </div>


                <div>
                    <Button type="submit" class="w-full"> Entrar </Button>
                </div>

                <div class="text-center text-sm">
                    <span class="text-muted-foreground">Não tens conta? </span>
                    <RouterLink to="/register" class="font-medium text-primary hover:text-primary/80">
                        Regista-te
                    </RouterLink>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'

import { useAuthStore } from '@/stores/auth'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

const authStore = useAuthStore()
const router = useRouter()

const formData = ref({
    email: 'test@example.com',
    password: 'password'
})

const handleSubmit = async () => {
    try {
        await toast.promise(authStore.login(formData.value), {
            loading: 'A entrar...',
            success: (data) => `Login efetuado - ${data?.name}`,
            error: (data) => `[API] Login falhou - ${data?.response?.data?.message ?? 'erro desconhecido'}`,
        })
        router.push('/')
    } catch {
        // The toast already shows the API error.
    }
}
</script>
