<script setup>
import { onMounted, ref } from 'vue'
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
  LogOut,
} from 'lucide-vue-next'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const apiOnline = ref(true)

const nav = [
  ['Dashboard', '/dashboard', LayoutDashboard],
  ['Staff & Accounts', '/employees', Users],
  ['Customers & Vehicles', '/customers', CarFront],
  ['Repair & Services', '/repairs', ClipboardList],
  ['Inventory & Spare Parts', '/inventory', Package],
  ['Sales & Payments', '/sales', Wallet],
  ['Reports & Analytics', '/reports', ChartNoAxesCombined],
]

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
          v-for="item in nav"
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
          <button type="button" class="side-logout" title="Sign out" @click="handleLogout">
            <LogOut class="w-3.5 h-3.5" />
            <span>Sign out</span>
          </button>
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
  </div>
</template>
