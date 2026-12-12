<template>
    <div class="flex min-h-screen items-center justify-center bg-background px-4 py-12 sm:px-6 lg:px-8">
        <div class="w-full max-w-md space-y-8">
            <div>
                <h2 class="mt-6 text-center text-3xl font-bold tracking-tight text-foreground">
                    Criar conta
                </h2>
                <p class="mt-2 text-center text-sm text-muted-foreground">
                    Regista-te para jogar, competir e gerir a tua carteira.
                </p>
            </div>

            <form class="mt-8 space-y-6" @submit.prevent="handleSubmit">
                <div class="space-y-4 rounded-md shadow-sm">
                    <div>
                        <label for="name" class="block text-sm font-medium text-foreground mb-1">
                            Nome
                        </label>
                        <Input id="name" v-model="formData.name" type="text" autocomplete="name" required
                            placeholder="O teu nome" />
                    </div>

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
                        <Input id="password" v-model="formData.password" type="password"
                            autocomplete="new-password" required placeholder="••••••••" />
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-foreground mb-1">
                            Confirmar palavra-passe
                        </label>
                        <Input id="password_confirmation" v-model="formData.password_confirmation" type="password"
                            autocomplete="new-password" required placeholder="••••••••" />
                    </div>
                </div>

                <div>
                    <Button type="submit" class="w-full"> Registar </Button>
                </div>

                <div class="text-center text-sm">
                    <span class="text-muted-foreground">Já tens conta? </span>
                    <RouterLink to="/login" class="font-medium text-primary hover:text-primary/80">
                        Entrar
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
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
})

const handleSubmit = async () => {
    if (formData.value.password !== formData.value.password_confirmation) {
        toast.error('As palavras-passe não coincidem')
        return
    }

    const payload = {
        name: formData.value.name,
        email: formData.value.email,
        password: formData.value.password,
    }

    try {
        await toast.promise(authStore.register(payload), {
            loading: 'A criar conta...',
            success: (user) => `Conta criada - ${user?.name}`,
            error: (data) => `[API] Registo falhou - ${data?.response?.data?.message ?? 'erro desconhecido'}`,
        })
        router.push('/')
    } catch {
        // The toast already shows the API error.
    }
}
</script>
