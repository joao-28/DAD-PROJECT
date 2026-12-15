<script setup>
import { inject, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import axios from 'axios'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const apiBaseURL = inject('apiBaseURL')
const authStore = useAuthStore()

const form = reactive({
  subject: '',
  description: '',
  email: '',
  pageUrl: '',
})

const errors = ref({})
const generalError = ref(null)
const sending = ref(false)
const sent = ref(false)

const inputClass = (field) =>
  `w-full rounded-md border bg-card px-3 py-2 text-sm ${
    errors.value[field] ? 'border-red-500' : 'border-border'
  }`

const validate = () => {
  const next = {}
  const subject = form.subject.trim()
  const description = form.description.trim()
  const email = form.email.trim()

  if (!subject) {
    next.subject = 'Indica um assunto para o relatório.'
  } else if (subject.length > 150) {
    next.subject = 'O assunto não pode ter mais de 150 caracteres.'
  }

  if (description.length < 10) {
    next.description = 'Descreve o problema com pelo menos 10 caracteres.'
  } else if (description.length > 5000) {
    next.description = 'A descrição não pode ter mais de 5000 caracteres.'
  }

  if (!authStore.isLoggedIn) {
    if (!email) {
      next.email = 'Indica um email para te podermos responder.'
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      next.email = 'Indica um email válido.'
    }
  }

  if (form.pageUrl.trim().length > 2048) {
    next.pageUrl = 'O endereço da página é demasiado longo.'
  }

  errors.value = next

  return Object.keys(next).length === 0
}

const submit = async () => {
  if (sending.value) return

  generalError.value = null

  if (!validate()) return

  const payload = {
    subject: form.subject.trim(),
    description: form.description.trim(),
  }

  if (form.pageUrl.trim()) payload.page_url = form.pageUrl.trim()
  if (!authStore.isLoggedIn) payload.email = form.email.trim()

  sending.value = true

  try {
    await axios.post(`${apiBaseURL}/bug-reports`, payload)
    sent.value = true
    toast.success('Relatório enviado. Obrigado pela ajuda!')
    form.subject = ''
    form.description = ''
    form.pageUrl = ''
    errors.value = {}
  } catch (error) {
    const status = error?.response?.status
    const data = error?.response?.data
    const serverErrors = data?.errors ?? {}

    if (serverErrors && typeof serverErrors === 'object') {
      const mapped = {}

      for (const [key, value] of Object.entries(serverErrors)) {
        mapped[key] = Array.isArray(value) ? value[0] : String(value)
      }

      errors.value = mapped
    }

    generalError.value =
      status === 429
        ? 'Enviaste demasiados relatórios seguidos. Tenta novamente dentro de alguns minutos.'
        : data?.message ?? 'Não foi possível enviar o relatório. Tenta novamente.'
  } finally {
    sending.value = false
  }
}

const reportAnother = () => {
  sent.value = false
  generalError.value = null
  errors.value = {}
}
</script>

<template>
  <div class="mx-auto max-w-2xl px-4 py-8">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="text-3xl font-extrabold">Reportar um bug</h1>
        <p class="mt-2 text-muted-foreground">
          Encontraste um problema? Descreve o que aconteceu para o podermos corrigir.
        </p>
      </div>

      <Button as-child variant="outline" class="border-foreground">
        <RouterLink to="/settings">Definições</RouterLink>
      </Button>
    </div>

    <section
      v-if="sent"
      class="mt-8 rounded-xl border border-[#A9C98A] bg-[#F0F8E8] p-6 text-center"
    >
      <p class="text-lg font-bold text-[#2F4A22]">Obrigado pelo teu relatório!</p>
      <p class="mt-2 text-sm text-muted-foreground">
        A equipa vai analisar o problema. Se indicaste um email, poderemos entrar em contacto.
      </p>
      <div class="mt-5 flex flex-wrap justify-center gap-3">
        <Button variant="outline" class="border-foreground" @click="reportAnother">
          Reportar outro bug
        </Button>
        <Button as-child>
          <RouterLink to="/">Voltar ao início</RouterLink>
        </Button>
      </div>
    </section>

    <form
      v-else
      class="mt-6 space-y-5 rounded-xl border bg-card p-5"
      novalidate
      @submit.prevent="submit"
    >
      <div>
        <label for="bug-subject" class="block text-sm font-semibold">
          Assunto <span class="text-red-600">*</span>
        </label>
        <input
          id="bug-subject"
          v-model="form.subject"
          type="text"
          maxlength="150"
          :class="inputClass('subject')"
          class="mt-1"
          placeholder="Ex.: A peça desapareceu durante uma captura múltipla"
          :aria-invalid="Boolean(errors.subject)"
        />
        <p v-if="errors.subject" role="alert" class="mt-1 text-xs font-semibold text-red-700">
          {{ errors.subject }}
        </p>
      </div>

      <div>
        <label for="bug-description" class="block text-sm font-semibold">
          Descrição <span class="text-red-600">*</span>
        </label>
        <textarea
          id="bug-description"
          v-model="form.description"
          rows="6"
          maxlength="5000"
          :class="inputClass('description')"
          class="mt-1 resize-y"
          placeholder="O que estavas a fazer, o que esperavas e o que aconteceu."
          :aria-invalid="Boolean(errors.description)"
        />
        <div class="mt-1 flex flex-wrap justify-between gap-2 text-xs text-muted-foreground">
          <span v-if="errors.description" role="alert" class="font-semibold text-red-700">
            {{ errors.description }}
          </span>
          <span v-else>Mínimo de 10 caracteres.</span>
          <span class="tabular-nums">{{ form.description.length }}/5000</span>
        </div>
      </div>

      <div>
        <label for="bug-page" class="block text-sm font-semibold">
          Página onde aconteceu <span class="font-normal text-muted-foreground">(opcional)</span>
        </label>
        <input
          id="bug-page"
          v-model="form.pageUrl"
          type="text"
          maxlength="2048"
          :class="inputClass('pageUrl')"
          class="mt-1"
          placeholder="/play ou https://…"
          :aria-invalid="Boolean(errors.pageUrl)"
        />
        <p v-if="errors.pageUrl" role="alert" class="mt-1 text-xs font-semibold text-red-700">
          {{ errors.pageUrl }}
        </p>
      </div>

      <div v-if="authStore.isLoggedIn">
        <p class="text-sm font-semibold">Contacto</p>
        <p class="mt-1 text-sm text-muted-foreground">
          As respostas serão enviadas para
          <span class="font-semibold text-foreground">{{ authStore.currentUser?.email }}</span>.
        </p>
      </div>

      <div v-else>
        <label for="bug-email" class="block text-sm font-semibold">
          Email de contacto <span class="text-red-600">*</span>
        </label>
        <input
          id="bug-email"
          v-model="form.email"
          type="email"
          maxlength="255"
          :class="inputClass('email')"
          class="mt-1"
          placeholder="tu@exemplo.pt"
          :aria-invalid="Boolean(errors.email)"
        />
        <p v-if="errors.email" role="alert" class="mt-1 text-xs font-semibold text-red-700">
          {{ errors.email }}
        </p>
      </div>

      <p
        v-if="generalError"
        role="alert"
        class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700"
      >
        {{ generalError }}
      </p>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted-foreground">
          <span v-if="!authStore.isLoggedIn">
            <RouterLink to="/login" class="font-semibold text-primary underline">
              Entra na tua conta
            </RouterLink>
            para não teres de indicar o email.
          </span>
        </p>
        <Button type="submit" size="lg" :disabled="sending">
          {{ sending ? 'A enviar…' : 'Enviar relatório' }}
        </Button>
      </div>
    </form>
  </div>
</template>
