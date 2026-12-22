<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  LayoutDashboard,
  Users,
  CarFront,
  ClipboardList,
  ClipboardCheck,
  Package,
  Wallet,
  ChartNoAxesCombined,
  KeyRound,
  LogOut,
  X,
  Settings,
  History,
  Bell,
  Search,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { getDashboardPathForRole, useAuthStore } from '@/stores/auth'
import PitstopLogo from '@/components/PitstopLogo.vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const apiOnline = ref(true)
const globalSearch = ref('')
const notifOpen = ref(false)
const notifications = ref([])
const notifLoading = ref(false)
let notificationRefreshTimer = null

const role = computed(() => auth.user?.role || 'staff')
const dashboardPath = computed(() => getDashboardPathForRole(role.value))

const visibleNav = computed(() => {
  const items = []
  if (['admin', 'manager'].includes(role.value)) {
    items.push({ label: 'Admin Dashboard', to: '/admin/dashboard', icon: LayoutDashboard })
  } else if (role.value === 'mechanic') {
    items.push({ label: 'Mechanic Dashboard', to: '/mechanic/dashboard', icon: LayoutDashboard })
  } else {
    items.push({ label: role.value === 'cashier' ? 'Desk Dashboard' : 'Reception Dashboard', to: '/staff/dashboard', icon: LayoutDashboard })
  }
  if (auth.permissions?.can_view_customers) items.push({ label: 'Customers & Vehicles', to: '/customers', icon: CarFront })
  if (auth.permissions?.can_manage_repairs && role.value !== 'mechanic') items.push({ label: 'Appointments & Repairs', to: '/repairs', icon: ClipboardList })
  if (auth.permissions?.can_manage_users) items.push({ label: 'Staff & Mechanics', to: '/employees', icon: Users })
  if (auth.permissions?.can_view_inventory || auth.permissions?.can_manage_inventory) items.push({ label: 'Inventory & Spare Parts', to: '/inventory', icon: Package })
  if (auth.permissions?.can_process_payments) items.push({ label: 'Payments & Transactions', to: '/sales', icon: Wallet })
  if (auth.permissions?.can_view_financial_reports || auth.permissions?.can_view_repair_reports || auth.permissions?.can_view_inventory_reports) {
    items.push({ label: 'Reports & Analytics', to: '/reports', icon: ChartNoAxesCombined })
  }
  if (auth.permissions?.can_manage_settings) items.push({ label: 'System Settings', to: '/settings', icon: Settings })
  if (role.value === 'mechanic') {
    items.push(
      { label: 'My Repair Orders', to: '/mechanic/repairs?tab=orders', matchTab: 'orders', icon: ClipboardList },
      { label: 'Vehicle Inspection', to: '/mechanic/repairs?tab=inspection', matchTab: 'inspection', icon: ClipboardCheck },
      { label: 'Request Spare Parts', to: '/mechanic/repairs?tab=parts', matchTab: 'parts', icon: Package },
      { label: 'Repair History', to: '/mechanic/repairs?tab=history', matchTab: 'history', icon: History },
    )
  }
  return items
})

function isNavActive(item) {
  if (item.matchTab) {
    return route.path === '/mechanic/repairs' && (route.query.tab || 'orders') === item.matchTab
  }
  return route.path === item.to
}

async function loadNotifications() {
  if (notifLoading.value) return
  notifLoading.value = true
  try {
    const { data } = await api.get('/notifications')
    notifications.value = data.data || []
  } catch {
    notifications.value = []
  } finally {
    notifLoading.value = false
  }
}

function refreshVisibleNotifications() {
  if (document.visibilityState === 'visible') loadNotifications()
}

function toggleNotifications() {
  notifOpen.value = !notifOpen.value
  if (notifOpen.value) {
    loadNotifications()
  }
}

function openNotification(item) {
  notifOpen.value = false
  if (item.link) {
    router.push(item.link)
  }
}

function closeNotifications() {
  notifOpen.value = false
}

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
  window.addEventListener('click', closeNotifications)
  window.addEventListener('focus', refreshVisibleNotifications)
  document.addEventListener('visibilitychange', refreshVisibleNotifications)
  notificationRefreshTimer = window.setInterval(refreshVisibleNotifications, 30000)
  try {
    await api.get('/health')
    apiOnline.value = true
  } catch {
    apiOnline.value = false
  }
  loadNotifications()
})

onBeforeUnmount(() => {
  window.removeEventListener('click', closeNotifications)
  window.removeEventListener('focus', refreshVisibleNotifications)
  document.removeEventListener('visibilitychange', refreshVisibleNotifications)
  if (notificationRefreshTimer) window.clearInterval(notificationRefreshTimer)
})

function submitSearch() {
  const term = globalSearch.value.trim()
  if (!term) return
  if (role.value === 'mechanic') {
    router.push({ path: '/mechanic/repairs', query: { tab: 'orders' } })
    return
  }
  if (route.path.endsWith('/dashboard') || route.path === '/reports' || route.path === '/settings') {
    const fallbackPath = role.value === 'cashier' ? '/sales' : '/repairs'
    router.push({ path: fallbackPath, query: { search: term } })
  } else {
    router.push({ path: route.path, query: { search: term } })
  }
}

async function handleLogout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="shell">
    <aside class="sidebar">
      <RouterLink :to="dashboardPath" class="brand">
        <PitstopLogo theme="dark" size="sm" />
      </RouterLink>

      <p class="nav-caption">{{ auth.roleLabel.toUpperCase() }} MENU</p>
      <nav>
        <RouterLink
          v-for="item in visibleNav"
          :key="item.to"
          :to="item.to"
          class="nav-item"
          :class="{ active: isNavActive(item) }"
        >
          <component :is="item.icon" />
          <span>{{ item.label }}</span>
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
          <span class="live-dot" :class="{ offline: !apiOnline }" />
          <span>{{ apiOnline ? 'System online' : 'System offline' }}</span>
        </div>
      </div>
    </aside>

    <main class="main">
      <header class="topbar">
        <div>
          <small>PITSTOP AUTO HUB / {{ auth.roleLabel.toUpperCase() }}</small>
          <h1>{{ route.meta.title || 'Dashboard' }}</h1>
        </div>

        <div class="top-actions">
          <form v-if="role !== 'mechanic'" class="search" @submit.prevent="submitSearch">
            <Search />
            <input v-model="globalSearch" placeholder="Search records..." />
          </form>

          <!-- Role-Specific Live Notifications Bell -->
          <div class="relative" @click.stop>
            <button
              type="button"
              class="notif-btn"
              aria-label="Role Notifications"
              title="Notifications"
              @click="toggleNotifications"
            >
              <Bell class="w-4 h-4" />
              <span v-if="notifications.length" class="notif-badge">
                {{ notifications.length > 9 ? '9+' : notifications.length }}
              </span>
            </button>

            <div v-if="notifOpen" class="notif-panel">
              <div class="notif-head">
                <div>
                  <strong>{{ auth.roleLabel }} Alerts</strong>
                  <small>{{ notifications.length }} active notification(s)</small>
                </div>
                <button type="button" class="icon-btn" @click="notifOpen = false">
                  <X class="w-3.5 h-3.5" />
                </button>
              </div>

              <div v-if="notifLoading" class="p-4 text-center text-xs text-slate-500">
                Loading alerts...
              </div>
              <div v-else-if="!notifications.length" class="p-4 text-center text-xs text-slate-500">
                All caught up! No pending alerts for your role.
              </div>
              <div v-else class="notif-list">
                <button
                  v-for="item in notifications"
                  :key="item.id"
                  type="button"
                  class="notif-item"
                  @click="openNotification(item)"
                >
                  <div class="flex items-center justify-between gap-2">
                    <span class="notif-cat" :class="item.severity">{{ item.category }}</span>
                  </div>
                  <b>{{ item.title }}</b>
                  <small>{{ item.detail }}</small>
                </button>
              </div>
            </div>
          </div>

          <div class="user">
            <span>{{ auth.initials }}</span>
            <div>
              <b>{{ auth.user?.name || 'Staff User' }}</b>
              <small>{{ auth.roleLabel }}</small>
            </div>
          </div>

        </div>
      </header>

      <section class="content">
        <RouterView />
      </section>

      <footer>
        <span>Pitstop Auto Hub — Workshop Management</span>
        <span>
          <RouterLink to="/" class="underline mr-3">Customer Homepage</RouterLink>
          Pitstop Staff Portal
        </span>
      </footer>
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

<style scoped>
.notif-btn {
  position: relative;
  width: 36px;
  height: 36px;
  border-radius: 9px;
  border: 1px solid #e8eaf0;
  background: #ffffff;
  color: #475569;
  display: grid;
  place-items: center;
  transition: border-color 0.15s, color 0.15s;
}

.notif-btn:hover {
  border-color: #cbd5e1;
  color: #ef633b;
}

.notif-badge {
  position: absolute;
  top: -4px;
  right: -4px;
  min-width: 17px;
  height: 17px;
  padding: 0 4px;
  border-radius: 999px;
  background: #ef633b;
  color: #ffffff;
  font-size: 9.5px;
  font-weight: 800;
  display: grid;
  place-items: center;
  border: 2px solid #ffffff;
}

.notif-panel {
  position: absolute;
  right: 0;
  top: 44px;
  width: min(340px, 86vw);
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  box-shadow: 0 18px 42px rgba(15, 23, 42, 0.16);
  z-index: 60;
  overflow: hidden;
}

.notif-head {
  padding: 12px 14px;
  background: #0f172a;
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.notif-head strong {
  display: block;
  font-size: 12px;
}

.notif-head small {
  display: block;
  font-size: 10px;
  color: #94a3b8;
  margin-top: 1px;
}

.notif-list {
  max-height: 340px;
  overflow-y: auto;
  display: grid;
}

.notif-item {
  text-align: left;
  border: 0;
  border-bottom: 1px solid #f1f5f9;
  background: #ffffff;
  padding: 11px 14px;
  display: grid;
  gap: 3px;
  transition: background 0.12s;
}

.notif-item:hover {
  background: #f8fafc;
}

.notif-item b {
  font-size: 12px;
  color: #0f172a;
}

.notif-item small {
  font-size: 11px;
  color: #64748b;
  line-height: 1.4;
}

.notif-cat {
  font-size: 9.5px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.6px;
  padding: 2px 7px;
  border-radius: 999px;
  background: #eff6ff;
  color: #1d4ed8;
}

.notif-cat.warn {
  background: #fff7ed;
  color: #c2410c;
}

.notif-cat.urgent {
  background: #fef2f2;
  color: #b91c1c;
}

.notif-cat.good {
  background: #ecfdf5;
  color: #15803d;
}
</style>
