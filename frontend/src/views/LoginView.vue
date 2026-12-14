<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Wrench, ArrowRight } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const auth = useAuthStore()

const email = ref('')
const password = ref('')

async function handleLogin() {
  const ok = await auth.login(email.value, password.value)
  if (ok) {
    router.push({ name: 'dashboard' })
  }
}
</script>

<template>
  <main class="login">
    <section class="login-art">
      <div class="brand">
        <span class="mark"><Wrench /></span>
        <b>CARREPAIR</b>
      </div>
      <div>
        <small>AUTOMOTIVE WORKSHOP MANAGEMENT</small>
        <h1>
          Built for the<br />
          <em>work that moves</em><br />
          you forward.
        </h1>
        <p>One workspace for every customer, repair, part, and payment.</p>
      </div>
      <small>PRECISION SERVICE · TRUSTED WORK · BETTER PERFORMANCE</small>
    </section>

    <section class="login-side">
      <form @submit.prevent="handleLogin">
        <small>WELCOME BACK</small>
        <h2>Sign in to CarRepair</h2>
        <p>Enter your account details to access the workshop API.</p>

        <div v-if="auth.error" class="alert-banner">
          <span>{{ auth.error }}</span>
        </div>

        <label>
          Email address
          <input v-model="email" type="email" autocomplete="email" required />
        </label>

        <label>
          Password
          <input v-model="password" type="password" autocomplete="current-password" required />
        </label>

        <button class="primary" :disabled="auth.loading">
          {{ auth.loading ? 'Signing in...' : 'Sign in' }}
          <ArrowRight />
        </button>

        <small class="hint">
          Authenticated via Laravel Sanctum personal access tokens.
        </small>
        <div class="text-center mt-4">
          <RouterLink to="/" class="text-xs text-slate-600 underline">
            ← Back to Customer Appointment Booking
          </RouterLink>
        </div>
      </form>
    </section>
  </main>
</template>
