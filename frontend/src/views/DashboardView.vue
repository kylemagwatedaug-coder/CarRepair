<script setup>
import { computed, onMounted, ref } from 'vue'
import {
  Wrench,
  CheckCircle2,
  Users,
  Wallet,
  ArrowRight,
  AlertTriangle,
  CalendarDays,
  ClipboardList,
  Clock,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const role = computed(() => auth.user?.role || 'staff')
const isAdmin = computed(() => ['admin', 'manager'].includes(role.value))
const isMechanic = computed(() => role.value === 'mechanic')
const canViewSales = computed(() => ['admin', 'manager', 'cashier'].includes(role.value))

const loading = ref(true)
const error = ref('')
const dashboard = ref({
  customers: 0,
  open_repairs: 0,
  completed_repairs: 0,
  pending_appointments: 0,
  pending_inspection: 0,
  ready_for_pickup: 0,
  sales_total: null,
  low_stock: 0,
})
const recentOrders = ref([])
const lowStockParts = ref([])

function formatCurrency(value) {
  return new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    maximumFractionDigits: 2,
  }).format(Number(value || 0))
}

function statusClass(status) {
  if (status === 'Completed' || status === 'Confirmed') return 'good'
  if (status === 'Waiting Approval' || status === 'Pending') return 'warn'
  if (status === 'Quality Check' || status === 'Ready for Pickup') return 'blue'
  if (status === 'Cancelled') return 'muted'
  return ''
}

const heroContent = computed(() => {
  if (isMechanic.value) {
    return {
      kicker: '● MECHANIC WORKBENCH',
      titleTop: 'Inspect, repair, and',
      titleAccent: 'deliver with precision.',
      desc: 'Review your assigned vehicles, reported customer issues, inspection notes, and live repair statuses.',
      primaryLabel: 'Open assigned repairs',
      primaryTo: '/repairs',
      tagLabel: 'MECHANIC PORTAL',
    }
  }
  if (isAdmin.value) {
    return {
      kicker: '● ADMINISTRATOR OVERVIEW',
      titleTop: 'Keep every vehicle',
      titleAccent: 'running at its best.',
      desc: 'Manage staff accounts, customer vehicles, repair operations, inventory, and financial analytics in one place.',
      primaryLabel: 'Manage repair orders',
      primaryTo: '/repairs',
      tagLabel: 'ADMIN CONTROL',
    }
  }
  return {
    kicker: '● STAFF & RECEPTION DESK',
    titleTop: 'Coordinate every visit',
    titleAccent: 'from booking to pickup.',
    desc: 'Register walk-in customers, confirm online appointments, create repair orders, and track service progress.',
    primaryLabel: role.value === 'cashier' ? 'Open sales & payments' : 'Manage appointments & repairs',
    primaryTo: role.value === 'cashier' ? '/sales' : '/repairs',
    tagLabel: 'STAFF PORTAL',
  }
})

const statCards = computed(() => {
  if (isMechanic.value) {
    return [
      ['My Active Repairs', String(dashboard.value.open_repairs || 0), 'Assigned jobs in progress', Wrench],
      ['Pending / Diagnosing', String(dashboard.value.pending_inspection || 0), 'Awaiting inspection or diagnosis', Clock],
      ['Ready for Pickup', String(dashboard.value.ready_for_pickup || 0), 'Awaiting customer release', ClipboardList],
      ['My Completed Jobs', String(dashboard.value.completed_repairs || 0), 'Finished assigned repairs', CheckCircle2],
    ]
  }

  if (canViewSales.value) {
    return [
      ['Active Repair Orders', String(dashboard.value.open_repairs || 0), 'Open & in-progress jobs', Wrench],
      ['Completed Repairs', String(dashboard.value.completed_repairs || 0), 'Closed repair orders', CheckCircle2],
      ['Registered Customers', String(dashboard.value.customers || 0), 'Active customer profiles', Users],
      ['Total Collected Sales', formatCurrency(dashboard.value.sales_total || 0), 'Recorded payments (net of reversals)', Wallet],
    ]
  }

  return [
    ['Active Repair Orders', String(dashboard.value.open_repairs || 0), 'Open & in-progress jobs', Wrench],
    ['Pending Appointments', String(dashboard.value.pending_appointments || 0), 'Awaiting staff confirmation', Clock],
    ['Registered Customers', String(dashboard.value.customers || 0), 'Active customer profiles', Users],
    ['Completed Repairs', String(dashboard.value.completed_repairs || 0), 'Closed repair orders', CheckCircle2],
  ]
})

async function loadDashboard() {
  loading.value = true
  error.value = ''
  try {
    const requests = [api.get('/reports/dashboard')]

    if (role.value !== 'cashier') {
      requests.push(api.get('/repair-orders', { params: { per_page: 6 } }))
    } else {
      requests.push(Promise.resolve({ data: { data: [] } }))
    }

    if (isAdmin.value) {
      requests.push(api.get('/reports/inventory'))
    } else {
      requests.push(Promise.resolve({ data: { low_stock: [] } }))
    }

    const [dashRes, ordersRes, invRes] = await Promise.all(requests)

    dashboard.value = dashRes.data
    recentOrders.value = ordersRes.data.data || []
    lowStockParts.value = invRes.data.low_stock || []
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load dashboard summary.')
  } finally {
    loading.value = false
  }
}

onMounted(loadDashboard)
</script>

<template>
  <div v-if="error" class="alert-banner">
    <span>{{ error }}</span>
    <button type="button" class="outline" @click="loadDashboard">Retry</button>
  </div>

  <div class="hero">
    <div class="hero-copy">
      <small>{{ heroContent.kicker }}</small>
      <h2>
        {{ heroContent.titleTop }}<br />
        <em>{{ heroContent.titleAccent }}</em>
      </h2>
      <p>{{ heroContent.desc }}</p>
      <div class="flex flex-wrap items-center gap-2.5">
        <RouterLink :to="heroContent.primaryTo" class="primary">
          {{ heroContent.primaryLabel }} <ArrowRight />
        </RouterLink>
        <RouterLink
          v-if="!isMechanic && role !== 'cashier'"
          to="/customers"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #ffffff; border-color: rgba(255, 255, 255, 0.22);"
        >
          Register customer
        </RouterLink>
      </div>
    </div>

    <div class="hero-art">
      <div class="car-shape">PIT<br />STOP</div>
      <div class="hero-tag">
        {{ heroContent.tagLabel }}<br />
        <b>{{ auth.roleLabel.toUpperCase() }}</b>
      </div>
    </div>
  </div>

  <div class="section-title">
    <div>
      <small>AT A GLANCE</small>
      <h2>{{ isMechanic ? 'My assigned workload' : 'Workshop performance' }}</h2>
    </div>
    <span class="period">
      <CalendarDays />
      {{ loading ? 'Refreshing...' : `Signed in as ${auth.user?.name || auth.roleLabel}` }}
    </span>
  </div>

  <div class="stats">
    <article v-for="card in statCards" :key="card[0]" class="stat">
      <div>
        {{ card[0] }}
        <span><component :is="card[3]" /></span>
      </div>
      <strong>{{ card[1] }}</strong>
      <small>{{ card[2] }}</small>
    </article>
  </div>

  <div :class="isAdmin ? 'columns' : 'mt-4'">
    <article v-if="role !== 'cashier'" class="panel">
      <div class="panel-head">
        <div>
          <small>{{ isMechanic ? 'ASSIGNED WORK ORDERS' : 'LIVE WORKSHOP' }}</small>
          <h3>{{ isMechanic ? 'My assigned repair orders & reported issues' : 'Recent repair orders' }}</h3>
        </div>
        <RouterLink to="/repairs">{{ isMechanic ? 'Update status & notes →' : 'View all →' }}</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / CUSTOMER</th>
              <th>VEHICLE</th>
              <th v-if="isMechanic">REPORTED PROBLEM / DIAGNOSIS</th>
              <th v-else>MECHANIC</th>
              <th>STATUS</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in recentOrders" :key="order.id">
              <td>
                <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
                <small>{{ order.customer?.full_name || '—' }}</small>
              </td>
              <td>
                {{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model}` : '—' }}
                <small>{{ order.vehicle?.plate_no || '' }}</small>
              </td>
              <td v-if="isMechanic">
                <b>{{ order.diagnosis || 'Pending inspection' }}</b>
                <small>{{ order.notes || (order.services || []).map((s) => s.name).join(', ') || 'No customer notes' }}</small>
              </td>
              <td v-else>{{ order.mechanic?.full_name || 'Unassigned' }}</td>
              <td>
                <span class="badge" :class="statusClass(order.status)">
                  {{ order.status }}
                </span>
              </td>
            </tr>
            <tr v-if="!loading && !recentOrders.length">
              <td colspan="4" class="empty">
                {{ isMechanic ? 'No repair orders are currently assigned to you.' : 'No repair orders recorded yet.' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article v-if="isAdmin" class="panel stock">
      <div class="panel-head">
        <div>
          <small>INVENTORY WATCH</small>
          <h3>Low-stock alerts</h3>
        </div>
        <span class="badge">{{ dashboard.low_stock }} alerts</span>
      </div>

      <div v-for="part in lowStockParts.slice(0, 5)" :key="part.id" class="stock-row">
        <AlertTriangle />
        <div>
          <b>{{ part.name }}</b>
          <small>{{ part.sku }} · Reorder at {{ part.reorder_level }}</small>
        </div>
        <strong>{{ part.stock_qty }} left</strong>
      </div>

      <div v-if="!loading && !lowStockParts.length" class="empty">
        All spare parts are above reorder levels.
      </div>

      <RouterLink to="/inventory" class="stock-link">Manage inventory →</RouterLink>
    </article>
  </div>
</template>
