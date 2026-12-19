<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowRight, Eye, EyeOff } from 'lucide-vue-next'
import BrandLogo from '@/components/BrandLogo.vue'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const auth = useAuthStore()

const email = ref('')
const password = ref('')
const showPassword = ref(false)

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
        <BrandLogo :size="36" />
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
        <p>Enter your account details to access the workshop portal.</p>

        <div v-if="auth.error" class="alert-banner">
          <span>{{ auth.error }}</span>
        </div>

        <label>
          Email address
          <input v-model="email" type="email" autocomplete="email" required />
        </label>

        <label>
          Password
          <div class="password-wrap">
            <input
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="current-password"
              required
            />
            <button
              type="button"
              class="password-toggle"
              :aria-label="showPassword ? 'Hide password' : 'Show password'"
              :title="showPassword ? 'Hide password' : 'Show password'"
              @click="showPassword = !showPassword"
            >
              <EyeOff v-if="showPassword" class="w-4 h-4" />
              <Eye v-else class="w-4 h-4" />
            </button>
          </div>
        </label>

        <button class="primary" :disabled="auth.loading">
          {{ auth.loading ? 'Signing in...' : 'Sign in' }}
          <ArrowRight />
        </button>

        <small class="hint">
          Authorized workshop staff access only.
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

<style scoped>
.password-wrap {
  position: relative;
  display: flex;
  align-items: center;
}

.password-wrap input {
  width: 100%;
  padding-right: 40px;
}

.password-toggle {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  border: 0;
  background: transparent;
  color: #64748b;
  padding: 4px;
  display: grid;
  place-items: center;
  border-radius: 6px;
  cursor: pointer;
}

.password-toggle:hover {
  color: #0f172a;
}
</style>
