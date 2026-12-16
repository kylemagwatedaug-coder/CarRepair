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
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canViewSales = computed(() =>
  ['admin', 'manager', 'cashier'].includes(auth.user?.role)
)

const loading = ref(true)
const error = ref('')
const dashboard = ref({
  customers: 0,
  open_repairs: 0,
  completed_repairs: 0,
  sales_total: 0,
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

const statCards = computed(() => [
  ['Active Repair Orders', String(dashboard.value.open_repairs), 'Open & in-progress jobs', Wrench],
  ['Completed Repairs', String(dashboard.value.completed_repairs), 'Closed repair orders', CheckCircle2],
  ['Registered Customers', String(dashboard.value.customers), 'Active customer profiles', Users],
  canViewSales.value
    ? ['Total Collected Sales', formatCurrency(dashboard.value.sales_total), 'Recorded payments (net of reversals)', Wallet]
    : ['Low-Stock Parts', String(dashboard.value.low_stock), 'Parts at or below reorder level', AlertTriangle],
])

async function loadDashboard() {
  loading.value = true
  error.value = ''
  try {
    const [dashRes, ordersRes, invRes] = await Promise.all([
      api.get('/reports/dashboard'),
      api.get('/repair-orders', { params: { per_page: 5 } }),
      api.get('/reports/inventory'),
    ])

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
      <small>● WORKSHOP OVERVIEW</small>
      <h2>
        Keep every vehicle<br />
        <em>running at its best.</em>
      </h2>
      <p>
        Monitor repair operations, customers, inventory, and shop performance in one place.
      </p>
      <RouterLink to="/repairs" class="primary">
        View repair orders <ArrowRight />
      </RouterLink>
    </div>

    <div class="hero-art">
      <div class="car-shape">CAR<br />REPAIR</div>
      <div class="hero-tag">
        PRECISION SERVICE<br />
        <b>01 / 06</b>
      </div>
    </div>
  </div>

  <div class="section-title">
    <div>
      <small>AT A GLANCE</small>
      <h2>Workshop performance</h2>
    </div>
    <span class="period">
      <CalendarDays />
      {{ loading ? 'Refreshing...' : 'Live workshop summary' }}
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

  <div class="columns">
    <article class="panel">
      <div class="panel-head">
        <div>
          <small>LIVE WORKSHOP</small>
          <h3>Recent repair orders</h3>
        </div>
        <RouterLink to="/repairs">View all →</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / CUSTOMER</th>
              <th>VEHICLE</th>
              <th>MECHANIC</th>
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
              <td>{{ order.mechanic?.full_name || 'Unassigned' }}</td>
              <td>
                <span class="badge" :class="statusClass(order.status)">
                  {{ order.status }}
                </span>
              </td>
            </tr>
            <tr v-if="!loading && !recentOrders.length">
              <td colspan="4" class="empty">No repair orders recorded yet.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="panel stock">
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
