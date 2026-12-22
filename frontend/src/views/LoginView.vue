<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  Wrench,
  ArrowRight,
  ArrowLeft,
  Eye,
  EyeOff,
  ShieldCheck,
  ClipboardList,
  Lock,
  KeyRound,
  X,
  CheckCircle2,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import PitstopLogo from '@/components/PitstopLogo.vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const identifier = ref(localStorage.getItem('remembered_staff_login') || '')
const password = ref('')
const rememberMe = ref(Boolean(localStorage.getItem('remembered_staff_login')))
const showPassword = ref(false)

// Forgot Password modal state
const forgotOpen = ref(false)
const forgotStep = ref(1)
const forgotEmail = ref('')
const resetCode = ref('')
const newPassword = ref('')
const confirmNewPassword = ref('')
const showNewPassword = ref(false)
const forgotLoading = ref(false)
const forgotError = ref('')
const forgotNotice = ref('')

onMounted(() => {
  auth.error = ''
})

async function handleLogin() {
  const redirectPath = await auth.login(identifier.value, password.value, rememberMe.value)
  if (!redirectPath) return

  const requested = typeof route.query.redirect === 'string' ? route.query.redirect : ''
  if (requested && requested.startsWith('/') && !requested.startsWith('/login')) {
    router.push(requested)
  } else {
    router.push(redirectPath)
  }
}

function openForgotModal() {
  forgotOpen.value = true
  forgotStep.value = 1
  forgotError.value = ''
  forgotNotice.value = ''
  forgotEmail.value = identifier.value.includes('@') ? identifier.value.trim() : ''
  resetCode.value = ''
  newPassword.value = ''
  confirmNewPassword.value = ''
}

async function requestResetCode() {
  forgotLoading.value = true
  forgotError.value = ''
  forgotNotice.value = ''
  try {
    const { data } = await api.post('/forgot-password', {
      email: forgotEmail.value.trim(),
    })
    forgotStep.value = 2
    const logHint =
      data.mail_driver === 'log'
        ? ' (Mail is currently in local log mode — check storage/logs/laravel.log or contact the workshop administrator.)'
        : ''
    forgotNotice.value = `${data.message}${logHint}`
  } catch (err) {
    forgotError.value = formatApiError(err, 'Unable to request password reset code.')
  } finally {
    forgotLoading.value = false
  }
}

async function submitPasswordReset() {
  forgotError.value = ''
  if (newPassword.value !== confirmNewPassword.value) {
    forgotError.value = 'New password and confirmation do not match.'
    return
  }
  forgotLoading.value = true
  try {
    const { data } = await api.post('/reset-password', {
      email: forgotEmail.value.trim(),
      code: resetCode.value.trim(),
      password: newPassword.value,
      password_confirmation: confirmNewPassword.value,
    })
    forgotStep.value = 3
    forgotNotice.value = data.message || 'Password updated successfully.'
    identifier.value = forgotEmail.value.trim()
    password.value = ''
  } catch (err) {
    forgotError.value = formatApiError(err, 'Unable to reset password. Please check your 6-digit code.')
  } finally {
    forgotLoading.value = false
  }
}
</script>

<template>
  <main class="staff-login-page">
    <!-- Left Branding & Role Overview Showcase -->
    <section class="staff-login-art">
      <div class="staff-art-glow" />

      <RouterLink to="/" class="staff-brand" title="Return to Customer Homepage">
        <PitstopLogo theme="dark" size="lg" />
      </RouterLink>

      <div class="staff-art-copy">
        <div class="staff-pill">
          <Lock class="w-3.5 h-3.5" />
          AUTHORIZED PERSONNEL PORTAL
        </div>
        <h1>
          Built for the<br />
          <span>work that moves</span><br />
          you forward.
        </h1>
        <p>
          Unified workshop management for administrators, reception staff, and certified mechanics.
        </p>

        <div class="staff-role-cards">
          <div class="staff-role-card">
            <ShieldCheck class="w-4 h-4 text-[#ff705c] shrink-0" />
            <div>
              <b>Admin</b>
              <small>Full workshop, staff, inventory &amp; financial analytics</small>
            </div>
          </div>
          <div class="staff-role-card">
            <ClipboardList class="w-4 h-4 text-[#ff705c] shrink-0" />
            <div>
              <b>Staff / Receptionist</b>
              <small>Customer registration, walk-ins, appointments &amp; orders</small>
            </div>
          </div>
          <div class="staff-role-card">
            <Wrench class="w-4 h-4 text-[#ff705c] shrink-0" />
            <div>
              <b>Mechanic</b>
              <small>Assigned vehicles, diagnostics, status &amp; repair notes</small>
            </div>
          </div>
        </div>
      </div>

      <small class="staff-art-foot">PRECISION SERVICE · TRUSTED WORK · SECURE ACCESS</small>
    </section>

    <!-- Right Sign-In Panel -->
    <section class="staff-login-panel">
      <div class="staff-login-box">
        <div class="staff-mobile-brand">
          <RouterLink to="/" class="staff-brand dark">
            <PitstopLogo theme="light" size="md" />
          </RouterLink>
        </div>

        <form class="staff-login-form" @submit.prevent="handleLogin">
          <small class="staff-kicker">WELCOME BACK</small>
          <h2>Staff &amp; Admin Login</h2>
          <p class="staff-subtitle">
            Sign in with your registered workshop account to continue to your dashboard.
          </p>

          <div v-if="auth.error" class="alert-banner">
            <span>{{ auth.error }}</span>
          </div>

          <div class="staff-field">
            <label for="login-identifier">Email or Username</label>
            <input
              id="login-identifier"
              v-model="identifier"
              type="text"
              autocomplete="username"
              placeholder="Enter your email or username"
              required
            />
          </div>

          <div class="staff-field">
            <label for="login-password">Password</label>
            <div class="password-wrap">
              <input
                id="login-password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                placeholder="Enter your password"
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
          </div>

          <div class="staff-options-row">
            <label class="remember-check">
              <input v-model="rememberMe" type="checkbox" />
              <span>Remember me</span>
            </label>

            <button type="button" class="forgot-link" @click="openForgotModal">
              Forgot Password?
            </button>
          </div>

          <button type="submit" class="staff-submit-btn" :disabled="auth.loading">
            <span>{{ auth.loading ? 'Signing in...' : 'Login' }}</span>
            <ArrowRight class="w-4 h-4" />
          </button>

          <div class="staff-back-wrap">
            <RouterLink to="/register/staff" class="staff-back-link">
              Request a staff or mechanic account
            </RouterLink>
            <RouterLink to="/" class="staff-back-link">
              <ArrowLeft class="w-3.5 h-3.5" />
              <span>Back to Customer Homepage</span>
            </RouterLink>
          </div>
        </form>
      </div>
    </section>

    <!-- Forgot Password Modal -->
    <div v-if="forgotOpen" class="modal-backdrop" @click.self="forgotOpen = false">
      <div class="modal-card">
        <div class="modal-head" style="background: #111827; color: #ffffff;">
          <div class="flex items-center gap-2">
            <KeyRound class="w-4 h-4 text-[#ff705c]" />
            <h3 style="color: #ffffff;">Reset Staff Password</h3>
          </div>
          <button type="button" class="icon-btn" @click="forgotOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <form
          v-if="forgotStep === 1"
          class="modal-body"
          @submit.prevent="requestResetCode"
        >
          <div v-if="forgotError" class="alert-banner">{{ forgotError }}</div>
          <p class="text-xs text-slate-600 m-0 leading-relaxed">
            Enter your registered staff email address. We will send a 6-digit verification code to reset your password.
          </p>

          <div class="field">
            <label for="forgot-email">Registered Staff Email</label>
            <input
              id="forgot-email"
              v-model="forgotEmail"
              type="email"
              placeholder="Enter your registered staff email"
              required
            />
          </div>

          <div class="flex items-center justify-between gap-2 pt-2">
            <button type="button" class="outline" @click="forgotStep = 2">
              Already have a code?
            </button>
            <div class="flex gap-2">
              <button type="button" class="outline" @click="forgotOpen = false">Cancel</button>
              <button type="submit" class="primary" :disabled="forgotLoading">
                {{ forgotLoading ? 'Sending...' : 'Send Reset Code' }}
              </button>
            </div>
          </div>
        </form>

        <form
          v-else-if="forgotStep === 2"
          class="modal-body"
          @submit.prevent="submitPasswordReset"
        >
          <div v-if="forgotError" class="alert-banner">{{ forgotError }}</div>
          <div v-if="forgotNotice" class="success-banner">{{ forgotNotice }}</div>

          <div class="field">
            <label for="reset-email">Staff Email</label>
            <input id="reset-email" v-model="forgotEmail" type="email" required />
          </div>

          <div class="field">
            <label for="reset-code">6-Digit Verification Code</label>
            <input
              id="reset-code"
              v-model="resetCode"
              type="text"
              inputmode="numeric"
              maxlength="6"
              placeholder="123456"
              required
            />
          </div>

          <div class="field">
            <label for="reset-new-pw">New Password (min. 8 characters)</label>
            <div class="password-wrap">
              <input
                id="reset-new-pw"
                v-model="newPassword"
                :type="showNewPassword ? 'text' : 'password'"
                minlength="8"
                required
              />
              <button
                type="button"
                class="password-toggle"
                @click="showNewPassword = !showNewPassword"
              >
                <EyeOff v-if="showNewPassword" class="w-4 h-4" />
                <Eye v-else class="w-4 h-4" />
              </button>
            </div>
          </div>

          <div class="field">
            <label for="reset-confirm-pw">Confirm New Password</label>
            <input
              id="reset-confirm-pw"
              v-model="confirmNewPassword"
              :type="showNewPassword ? 'text' : 'password'"
              minlength="8"
              required
            />
          </div>

          <div class="flex items-center justify-between gap-2 pt-2">
            <button type="button" class="outline" @click="forgotStep = 1">Back</button>
            <button type="submit" class="primary" :disabled="forgotLoading">
              {{ forgotLoading ? 'Updating...' : 'Update Password' }}
            </button>
          </div>
        </form>

        <div v-else class="modal-body text-center py-6">
          <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 grid place-items-center mx-auto">
            <CheckCircle2 class="w-7 h-7" />
          </div>
          <h4 class="m-0 text-base font-extrabold text-slate-900">Password Updated</h4>
          <p class="m-0 text-xs text-slate-600">{{ forgotNotice }}</p>
          <div class="pt-2">
            <button type="button" class="primary" @click="forgotOpen = false">
              Return to Login
            </button>
          </div>
        </div>
      </div>
    </div>
  </main>
</template>

<style scoped>
.staff-login-page {
  min-height: 100vh;
  display: grid;
  grid-template-columns: 1.08fr 0.92fr;
  background: #ffffff;
}

.staff-login-art {
  position: relative;
  overflow: hidden;
  background: linear-gradient(135deg, #0d1320 0%, #172133 58%, #111827 100%);
  color: #ffffff;
  padding: clamp(28px, 5vw, 56px);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 28px;
}

.staff-art-glow {
  position: absolute;
  right: -80px;
  top: 12%;
  width: 380px;
  height: 380px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(228, 71, 50, 0.22), transparent 70%);
  pointer-events: none;
}

.staff-brand {
  position: relative;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  gap: 11px;
  color: #ffffff;
  width: fit-content;
  transition: transform 0.18s ease;
}

.staff-brand.dark {
  color: #111827;
}

.staff-brand:hover {
  transform: translateY(-1px);
}

.staff-brand b {
  display: block;
  font-size: 19px;
  letter-spacing: -0.02em;
  line-height: 1.1;
}

.staff-brand small {
  display: block;
  font-size: 9px;
  letter-spacing: 1.6px;
  color: #9da7b7;
  margin-top: 2px;
}

.staff-logo-badge {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  background: linear-gradient(135deg, #ef5945, #d63b26);
  color: #ffffff;
  display: grid;
  place-items: center;
  box-shadow: 0 6px 16px rgba(228, 71, 50, 0.36);
}

.staff-art-copy {
  position: relative;
  z-index: 2;
  max-width: 500px;
}

.staff-pill {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  border: 1px solid rgba(255, 112, 92, 0.38);
  background: rgba(228, 71, 50, 0.14);
  color: #ff8573;
  padding: 5px 13px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 1.2px;
}

.staff-art-copy h1 {
  font-size: clamp(34px, 4.2vw, 54px);
  line-height: 1.05;
  letter-spacing: -0.03em;
  font-weight: 800;
  margin: 18px 0 12px;
}

.staff-art-copy h1 span {
  color: #ff705c;
}

.staff-art-copy p {
  font-size: 14px;
  line-height: 1.65;
  color: #cbd5e1;
  margin: 0 0 24px;
}

.staff-role-cards {
  display: grid;
  gap: 10px;
}

.staff-role-card {
  display: flex;
  align-items: flex-start;
  gap: 11px;
  padding: 11px 14px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.09);
}

.staff-role-card b {
  display: block;
  font-size: 12px;
  color: #f8fafc;
}

.staff-role-card small {
  display: block;
  font-size: 11px;
  color: #94a3b8;
  margin-top: 2px;
}

.staff-art-foot {
  position: relative;
  z-index: 2;
  font-size: 10px;
  letter-spacing: 1.4px;
  font-weight: 700;
  color: #94a3b8;
}

.staff-login-panel {
  display: grid;
  place-items: center;
  padding: 32px 24px;
  background: #f8fafc;
}

.staff-login-box {
  width: min(430px, 100%);
  background: #ffffff;
  border: 1px solid #e8eaf0;
  border-radius: 16px;
  padding: 34px 32px;
  box-shadow: 0 16px 40px rgba(15, 23, 42, 0.07);
}

.staff-mobile-brand {
  display: none;
  margin-bottom: 20px;
}

.staff-kicker {
  display: block;
  font-size: 10px;
  letter-spacing: 1.4px;
  font-weight: 800;
  color: #e44732;
}

.staff-login-form h2 {
  font-size: 26px;
  font-weight: 800;
  color: #111827;
  margin: 6px 0 6px;
  letter-spacing: -0.02em;
}

.staff-subtitle {
  font-size: 12.5px;
  color: #64748b;
  line-height: 1.5;
  margin: 0 0 22px;
}

.staff-field {
  display: grid;
  gap: 6px;
  margin-bottom: 16px;
}

.staff-field label {
  font-size: 12px;
  font-weight: 700;
  color: #1e293b;
}

.staff-field input {
  width: 100%;
  height: 44px;
  border: 1.5px solid #dbe1ea;
  border-radius: 10px;
  padding: 0 13px;
  font-size: 13px;
  color: #0f172a;
  background: #ffffff;
  transition: border-color 0.15s, box-shadow 0.15s;
}

.staff-field input:focus {
  outline: none;
  border-color: #e44732;
  box-shadow: 0 0 0 3px rgba(228, 71, 50, 0.12);
}

.password-wrap {
  position: relative;
  display: flex;
  align-items: center;
}

.password-wrap input {
  width: 100%;
  padding-right: 42px;
}

.password-toggle {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  border: 0;
  background: transparent;
  color: #64748b;
  padding: 5px;
  display: grid;
  place-items: center;
  border-radius: 6px;
  cursor: pointer;
}

.password-toggle:hover {
  color: #0f172a;
}

.staff-options-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin: 4px 0 18px;
}

.remember-check {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12px;
  font-weight: 600;
  color: #475569;
  cursor: pointer;
}

.remember-check input {
  width: 15px;
  height: 15px;
  accent-color: #e44732;
  cursor: pointer;
}

.forgot-link {
  border: 0;
  background: transparent;
  padding: 0;
  font-size: 12px;
  font-weight: 700;
  color: #e44732;
  cursor: pointer;
}

.forgot-link:hover {
  text-decoration: underline;
}

.staff-submit-btn {
  width: 100%;
  height: 46px;
  border: 0;
  border-radius: 10px;
  background: linear-gradient(180deg, #ef5945, #dc3f2a);
  color: #ffffff;
  font-size: 13.5px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  box-shadow: 0 10px 22px rgba(228, 71, 50, 0.28);
  transition: transform 0.15s, filter 0.15s;
}

.staff-submit-btn:hover:not(:disabled) {
  filter: brightness(1.05);
  transform: translateY(-1px);
}

.staff-submit-btn:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.staff-back-wrap {
  margin-top: 20px;
  padding-top: 16px;
  border-top: 1px solid #eef2f6;
  display: flex;
  justify-content: center;
}

.staff-back-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 700;
  color: #475569;
  transition: color 0.15s;
}

.staff-back-link:hover {
  color: #e44732;
}

@media (max-width: 900px) {
  .staff-login-page {
    grid-template-columns: 1fr;
  }
  .staff-login-art {
    display: none;
  }
  .staff-mobile-brand {
    display: block;
  }
  .staff-login-box {
    padding: 26px 22px;
  }
}
</style>
