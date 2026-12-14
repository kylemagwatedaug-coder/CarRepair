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
  Search,
  LogOut,
} from 'lucide-vue-next'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const apiOnline = ref(true)
const globalSearch = ref('')

const nav = [
  ['Dashboard', '/dashboard', LayoutDashboard],
  ['Authentication & Employees', '/employees', Users],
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

function submitSearch() {
  const term = globalSearch.value.trim()
  if (!term) return
  if (route.path === '/dashboard' || route.path === '/reports') {
    router.push({ path: '/repairs', query: { search: term } })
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

      <div class="side-foot">
        <span class="live-dot" :class="{ offline: !apiOnline }" />
        <span>{{ apiOnline ? 'API connected' : 'API unreachable' }}</span>
      </div>
    </aside>

    <main class="main">
      <header class="topbar">
        <div>
          <small>CARREPAIR / WORKSPACE</small>
          <h1>{{ route.meta.title || 'Dashboard' }}</h1>
        </div>

        <div class="top-actions">
          <form class="search" @submit.prevent="submitSearch">
            <Search />
            <input v-model="globalSearch" placeholder="Search records..." />
          </form>

          <div class="user">
            <span>{{ auth.initials }}</span>
            <div>
              <b>{{ auth.user?.name || 'Staff User' }}</b>
              <small>{{ auth.user?.role || 'staff' }}</small>
            </div>
          </div>

          <button type="button" class="logout-btn" @click="handleLogout">
            <LogOut class="w-3.5 h-3.5" />
            Sign out
          </button>
        </div>
      </header>

      <section class="content">
        <RouterView />
      </section>

      <footer>
        <span>CarRepair Workshop Management</span>
        <span>
          <RouterLink to="/" class="underline mr-3">Customer Booking Portal</RouterLink>
          Laravel Sanctum API · Vue 3 SPA
        </span>
      </footer>
    </main>
  </div>
</template>
