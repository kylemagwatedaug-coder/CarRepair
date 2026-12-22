<script setup>
import { reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { ArrowLeft, ArrowRight, CheckCircle2 } from 'lucide-vue-next'
import PitstopLogo from '@/components/PitstopLogo.vue'
import api, { formatApiError } from '@/services/api'

const router = useRouter()
const form = reactive({ name: '', email: '', role: 'staff', password: '', password_confirmation: '' })
const loading = ref(false)
const error = ref('')
const submitted = ref(false)

async function submitRequest() {
  loading.value = true
  error.value = ''
  try {
    await api.post('/register/staff', form)
    submitted.value = true
  } catch (err) {
    error.value = formatApiError(err, 'Unable to submit your account request.')
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <main class="register-page">
    <section class="register-card">
      <RouterLink to="/" class="register-brand"><PitstopLogo theme="light" size="md" /></RouterLink>
      <template v-if="!submitted">
        <small class="register-kicker">STAFF ACCESS REQUEST</small>
        <h1>Request an account</h1>
        <p class="register-intro">Submit your details for administrator review. You can sign in after approval.</p>
        <div v-if="error" class="register-error" role="alert">{{ error }}</div>
        <form class="register-form" @submit.prevent="submitRequest">
          <label>Full name<input v-model.trim="form.name" autocomplete="name" maxlength="120" required /></label>
          <label>Email address<input v-model.trim="form.email" type="email" autocomplete="email" maxlength="150" required /></label>
          <label>Account type
            <select v-model="form.role" required>
              <option value="staff">Staff / Receptionist</option>
              <option value="mechanic">Mechanic</option>
            </select>
          </label>
          <label>Password<input v-model="form.password" type="password" autocomplete="new-password" minlength="8" required /></label>
          <label>Confirm password<input v-model="form.password_confirmation" type="password" autocomplete="new-password" minlength="8" required /></label>
          <button class="register-submit" type="submit" :disabled="loading">
            {{ loading ? 'Submitting request…' : 'Submit for approval' }}<ArrowRight class="w-4 h-4" />
          </button>
        </form>
      </template>
      <section v-else class="register-success" aria-live="polite">
        <CheckCircle2 class="w-12 h-12" />
        <h1>Request submitted</h1>
        <p>Your account is pending administrator approval. You’ll be able to sign in once it’s approved.</p>
        <button class="register-submit" type="button" @click="router.push('/login')">Back to login<ArrowRight class="w-4 h-4" /></button>
      </section>
      <RouterLink v-if="!submitted" to="/login" class="register-back"><ArrowLeft class="w-4 h-4" /> Back to staff login</RouterLink>
    </section>
  </main>
</template>

<style scoped>
.register-page{min-height:100vh;display:grid;place-items:center;padding:20px 18px;background:linear-gradient(135deg,#111827,#1e293b 55%,#f8fafc 55%,#f8fafc)}
.register-card{width:min(100%,460px);padding:26px;border:1px solid #e2e8f0;border-radius:18px;background:#fff;box-shadow:0 24px 60px rgba(15,23,42,.14)}
.register-brand{display:flex;width:fit-content;margin-bottom:20px}.register-kicker{color:#e44732;font-size:10px;font-weight:800;letter-spacing:1.3px}
.register-card h1{margin:6px 0;font-size:25px;line-height:1.2;color:#111827}.register-intro,.register-success p{color:#64748b;line-height:1.5;margin:0 0 16px}
.register-form{display:grid;gap:10px}.register-form label{display:grid;gap:4px;color:#334155;font-size:12px;font-weight:700}
.register-form input,.register-form select{width:100%;min-height:40px;padding:8px 11px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#111827;font:inherit;font-size:13px;font-weight:500;box-sizing:border-box}
.register-form input:focus,.register-form select:focus{outline:3px solid rgba(228,71,50,.16);border-color:#e44732}
.register-submit{display:flex;align-items:center;justify-content:center;gap:9px;min-height:42px;margin-top:2px;border:0;border-radius:8px;background:#e44732;color:#fff;font-weight:800;cursor:pointer}.register-submit:disabled{opacity:.65;cursor:wait}
.register-back{display:flex;align-items:center;justify-content:center;gap:7px;margin-top:15px;color:#334155;font-size:12px;font-weight:700;text-decoration:none}
.register-error{margin:0 0 16px;padding:11px 13px;border:1px solid #fecaca;border-radius:9px;background:#fef2f2;color:#b91c1c;font-size:13px}
.register-success{text-align:center;padding:14px 0}.register-success>svg{color:#16a34a;margin:0 auto 8px}.register-success .register-submit{width:100%}
@media(max-width:540px){.register-page{background:#f8fafc;padding:16px 12px}.register-card{padding:22px 18px}}
</style>
