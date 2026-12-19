<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  Wrench,
  LayoutDashboard,
  Users,
  CarFront,
  ClipboardList,
  Package,
  Wallet,
  ChartNoAxesCombined,
  ExternalLink,
  KeyRound,
  LogOut,
  X,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const apiOnline = ref(true)

const nav = [
  ['Dashboard', '/dashboard', LayoutDashboard, null],
  ['Staff & Accounts', '/employees', Users, ['admin', 'manager']],
  ['Customers & Vehicles', '/customers', CarFront, ['admin', 'manager', 'service_advisor', 'staff']],
  ['Repair & Services', '/repairs', ClipboardList, null],
  ['Inventory & Spare Parts', '/inventory', Package, null],
  ['Sales & Payments', '/sales', Wallet, ['admin', 'manager', 'cashier', 'service_advisor']],
  ['Reports & Analytics', '/reports', ChartNoAxesCombined, null],
]

const visibleNav = computed(() =>
  nav.filter((item) => !item[3] || item[3].includes(auth.user?.role))
)

const passwordModalOpen = ref(false)
const passwordSaving = ref(false)
const passwordError = ref('')
const passwordSuccess = ref('')
const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})

function openPasswordModal() {
  passwordForm.current_password = ''
  passwordForm.password = ''
  passwordForm.password_confirmation = ''
  passwordError.value = ''
  passwordSuccess.value = ''
  passwordModalOpen.value = true
}

async function submitPasswordChange() {
  passwordSaving.value = true
  passwordError.value = ''
  passwordSuccess.value = ''
  try {
    const { data } = await api.post('/change-password', passwordForm)
    passwordSuccess.value = data.message || 'Password updated successfully.'
    passwordForm.current_password = ''
    passwordForm.password = ''
    passwordForm.password_confirmation = ''
  } catch (err) {
    passwordError.value = formatApiError(err, 'Unable to change password.')
  } finally {
    passwordSaving.value = false
  }
}

onMounted(async () => {
  try {
    await api.get('/health')
    apiOnline.value = true
  } catch {
    apiOnline.value = false
  }
})

async function handleLogout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="shell">
    <aside class="sidebar">
      <div class="brand">
        <span class="mark"><Wrench /></span>
        <span>
          <b>CARREPAIR</b>
          <small>WORKSHOP MANAGEMENT</small>
        </span>
      </div>

      <p class="nav-caption">WORKSPACE</p>
      <nav>
        <RouterLink
          v-for="item in visibleNav"
          :key="item[1]"
          :to="item[1]"
          class="nav-item"
          :class="{ active: route.path === item[1] }"
        >
          <component :is="item[2]" />
          <span>{{ item[0] }}</span>
        </RouterLink>
      </nav>

      <div class="side-bottom">
        <div class="side-user">
          <span class="side-avatar">{{ auth.initials }}</span>
          <div class="side-user-info">
            <b>{{ auth.user?.name || 'Staff User' }}</b>
            <small>{{ auth.user?.role || 'staff' }}</small>
          </div>
          <div class="flex items-center gap-1 shrink-0">
            <button
              type="button"
              class="side-logout"
              title="Change password"
              @click="openPasswordModal"
            >
              <KeyRound class="w-3.5 h-3.5" />
            </button>
            <button type="button" class="side-logout" title="Sign out" @click="handleLogout">
              <LogOut class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <div class="side-foot">
          <span class="flex items-center gap-2">
            <span class="live-dot" :class="{ offline: !apiOnline }" />
            <span>{{ apiOnline ? 'System online' : 'System offline' }}</span>
          </span>
          <RouterLink to="/" class="side-portal-link" title="Open Customer Booking Portal">
            <span>Booking Portal</span>
            <ExternalLink class="w-3 h-3" />
          </RouterLink>
        </div>
      </div>
    </aside>

    <main class="main">
      <section class="content">
        <RouterView />
      </section>
    </main>

    <div v-if="passwordModalOpen" class="modal-backdrop" @click.self="passwordModalOpen = false">
      <form class="modal-card" @submit.prevent="submitPasswordChange">
        <div class="modal-head">
          <h3>Change Account Password</h3>
          <button type="button" class="icon-btn" @click="passwordModalOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <div v-if="passwordError" class="alert-banner">{{ passwordError }}</div>
          <div v-if="passwordSuccess" class="success-banner">{{ passwordSuccess }}</div>

          <div class="field">
            <label for="cur-pass">Current Password</label>
            <input
              id="cur-pass"
              v-model="passwordForm.current_password"
              type="password"
              autocomplete="current-password"
              required
            />
          </div>

          <div class="field">
            <label for="new-pass">New Password (min 8 characters)</label>
            <input
              id="new-pass"
              v-model="passwordForm.password"
              type="password"
              minlength="8"
              autocomplete="new-password"
              required
            />
          </div>

          <div class="field">
            <label for="conf-pass">Confirm New Password</label>
            <input
              id="conf-pass"
              v-model="passwordForm.password_confirmation"
              type="password"
              minlength="8"
              autocomplete="new-password"
              required
            />
          </div>
        </div>

        <div class="modal-foot">
          <button type="button" class="outline" @click="passwordModalOpen = false">Close</button>
          <button type="submit" class="primary" :disabled="passwordSaving">
            {{ passwordSaving ? 'Updating...' : 'Update Password' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
