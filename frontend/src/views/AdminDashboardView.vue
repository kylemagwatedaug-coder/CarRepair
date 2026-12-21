<script setup>
import { computed, onMounted, ref } from 'vue'
import {
  Users,
  CarFront,
  CalendarCheck,
  UserPlus,
  Clock,
  Wrench,
  CheckCircle2,
  Wallet,
  AlertTriangle,
  TrendingUp,
  UserCheck,
  Settings,
  ArrowRight,
  CalendarDays,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency } from '@/config/modules'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const loading = ref(true)
const error = ref('')

const data = ref({
  total_customers: 0,
  total_vehicles: 0,
  total_appointments: 0,
  total_walk_ins: 0,
  today_appointments: 0,
  today_walk_ins: 0,
  available_mechanics: 0,
  pending_repairs: 0,
  ongoing_repairs: 0,
  ready_for_pickup: 0,
  completed_repairs: 0,
  total_revenue: 0,
  monthly_revenue: [],
  inventory_alerts: [],
  staff_availability: [],
  recent_orders: [],
})

const maxMonthlyRevenue = computed(() => {
  const maxVal = Math.max(0, ...(data.value.monthly_revenue || []).map((m) => Number(m.revenue || 0)))
  return maxVal > 0 ? maxVal : 1
})

const kpiCards = computed(() => [
  { label: 'Total Customers', value: String(data.value.total_customers || 0), sub: 'Registered client profiles', icon: Users },
  { label: 'Registered Vehicles', value: String(data.value.total_vehicles || 0), sub: 'Tracked workshop vehicles', icon: CarFront },
  { label: 'Total Appointments', value: String(data.value.total_appointments || 0), sub: 'Scheduled online bookings', icon: CalendarCheck },
  { label: 'Walk-in Customers', value: String(data.value.total_walk_ins || 0), sub: 'Direct workshop check-ins', icon: UserPlus },
  { label: "Today's Appointments", value: String(data.value.today_appointments || 0), sub: 'Scheduled arrivals today', icon: CalendarDays },
  { label: "Today's Walk-ins", value: String(data.value.today_walk_ins || 0), sub: 'Direct arrivals today', icon: UserPlus },
  { label: 'Pending Repair Orders', value: String(data.value.pending_repairs || 0), sub: 'Awaiting confirmation / start', icon: Clock },
  { label: 'Ongoing Repairs', value: String(data.value.ongoing_repairs || 0), sub: 'Active in service bays', icon: Wrench },
  { label: 'Completed Repairs', value: String(data.value.completed_repairs || 0), sub: `${data.value.ready_for_pickup || 0} ready for pickup`, icon: CheckCircle2 },
  { label: 'Available Mechanics', value: String(data.value.available_mechanics || 0), sub: 'Active mechanics without open work', icon: UserCheck },
  { label: 'Total Revenue', value: formatCurrency(data.value.total_revenue || 0), sub: 'Net collected payments', icon: Wallet },
])

function statusClass(status) {
  if (['Completed', 'Confirmed', 'Available'].includes(status)) return 'good'
  if (['Waiting Approval', 'Pending', 'Busy'].includes(status)) return 'warn'
  if (['Quality Check', 'Ready for Pickup', 'In Progress', 'Diagnosing'].includes(status)) return 'blue'
  if (['Cancelled', 'Inactive'].includes(status)) return 'muted'
  return ''
}

async function loadAdminDashboard() {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/reports/dashboard')
    data.value = { ...data.value, ...res.data }
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load admin dashboard metrics.')
  } finally {
    loading.value = false
  }
}

onMounted(loadAdminDashboard)
</script>

<template>
  <div v-if="error" class="alert-banner">
    <span>{{ error }}</span>
    <button type="button" class="outline" @click="loadAdminDashboard">Retry</button>
  </div>

  <!-- Executive Admin Hero -->
  <div class="hero">
    <div class="hero-copy">
      <small>● ADMINISTRATOR COMMAND CENTER</small>
      <h2>
        Full workshop control,<br />
        <em>real-time visibility.</em>
      </h2>
      <p>
        Oversee customers, vehicles, appointments, walk-ins, staff availability, inventory alerts, and monthly revenue analytics.
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink to="/reports" class="primary">
          Financial Analytics <ArrowRight />
        </RouterLink>
        <RouterLink
          to="/employees"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #fff; border-color: rgba(255, 255, 255, 0.22);"
        >
          Manage Staff &amp; Accounts
        </RouterLink>
        <RouterLink
          to="/settings"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #fff; border-color: rgba(255, 255, 255, 0.22);"
        >
          <Settings class="w-3.5 h-3.5" /> System Settings
        </RouterLink>
      </div>
    </div>

    <div class="hero-art">
      <div class="car-shape">PIT<br />STOP</div>
      <div class="hero-tag">
        ADMIN CONTROL<br />
        <b>{{ auth.roleLabel.toUpperCase() }}</b>
      </div>
    </div>
  </div>

  <div class="section-title">
    <div>
      <small>BUSINESS OVERVIEW</small>
      <h2>Workshop &amp; Financial KPIs</h2>
    </div>
    <span class="period">
      <CalendarDays />
      {{ loading ? 'Refreshing live metrics...' : 'Live database totals' }}
    </span>
  </div>

  <!-- 8-Metric Admin KPI Grid -->
  <div class="stats">
    <article v-for="card in kpiCards" :key="card.label" class="stat">
      <div>
        {{ card.label }}
        <span><component :is="card.icon" /></span>
      </div>
      <strong>{{ card.value }}</strong>
      <small>{{ card.sub }}</small>
    </article>
  </div>

  <!-- Monthly Revenue Analytics + Inventory Alerts -->
  <div class="columns">
    <article class="panel p-5">
      <div class="flex items-center justify-between gap-2 mb-4">
        <div>
          <div class="flex items-center gap-2">
            <TrendingUp class="w-4 h-4 text-[#ef633b]" />
            <h3 class="m-0 text-sm font-bold">Monthly Revenue Analytics (Last 6 Months)</h3>
          </div>
          <small class="text-slate-500">Net collected payments less audited reversals</small>
        </div>
        <RouterLink to="/reports" class="text-xs font-bold text-[#ef633b]">Full reports →</RouterLink>
      </div>

      <div v-if="!(data.monthly_revenue || []).length" class="empty">
        No monthly payment data yet.
      </div>
      <div v-else class="grid grid-cols-6 gap-3 items-end pt-4" style="min-height: 190px;">
        <div
          v-for="item in data.monthly_revenue"
          :key="item.key"
          class="flex flex-col items-center gap-1.5"
        >
          <span class="text-[10px] font-bold text-slate-700 text-center">
            {{ formatCurrency(item.revenue) }}
          </span>
          <div class="w-full h-32 rounded-lg bg-slate-100 flex items-end overflow-hidden p-1">
            <div
              class="w-full rounded-md transition-all duration-500"
              :style="{
                height: `${Math.max(8, Math.round((Number(item.revenue || 0) / maxMonthlyRevenue) * 100))}%`,
                background: Number(item.revenue || 0) > 0 ? 'linear-gradient(180deg, #ef633b, #c83c2b)' : '#cbd5e1',
              }"
              :title="`${item.month}: ${formatCurrency(item.revenue)} (${item.payments_count} payments)`"
            />
          </div>
          <span class="text-[11px] font-bold text-slate-600">{{ item.short }}</span>
          <span class="text-[10px] text-slate-400">{{ item.payments_count }} pay</span>
        </div>
      </div>
    </article>

    <article class="panel stock">
      <div class="panel-head">
        <div>
          <small>INVENTORY WATCH</small>
          <h3>Inventory Alerts</h3>
        </div>
        <span class="badge">{{ (data.inventory_alerts || []).length }} alerts</span>
      </div>

      <div v-for="part in (data.inventory_alerts || []).slice(0, 5)" :key="part.id" class="stock-row">
        <AlertTriangle />
        <div>
          <b>{{ part.name }}</b>
          <small>{{ part.sku }} · Reorder at {{ part.reorder_level }}</small>
        </div>
        <strong>{{ part.stock_qty }} left</strong>
      </div>

      <div v-if="!loading && !(data.inventory_alerts || []).length" class="empty">
        All spare parts are above reorder thresholds.
      </div>

      <RouterLink to="/inventory" class="stock-link">Manage inventory &amp; restock →</RouterLink>
    </article>
  </div>

  <!-- Staff & Mechanic Availability + Recent Repair Orders -->
  <div class="columns">
    <article class="panel">
      <div class="panel-head">
        <div>
          <small>LIVE OPERATIONS</small>
          <h3>Recent Repair Orders</h3>
        </div>
        <RouterLink to="/repairs">Manage all orders →</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / CUSTOMER</th>
              <th>VEHICLE</th>
              <th>TYPE / MECHANIC</th>
              <th>STATUS</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in data.recent_orders || []" :key="order.id">
              <td>
                <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
                <small>{{ order.customer?.full_name || '—' }}</small>
              </td>
              <td>
                {{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model}` : '—' }}
                <small>{{ order.vehicle?.plate_no || '' }}</small>
              </td>
              <td>
                <b>{{ order.mechanic?.full_name || 'Unassigned' }}</b>
                <small>{{ order.appointment_at ? 'Appointment' : 'Walk-in' }}</small>
              </td>
              <td>
                <span class="badge" :class="statusClass(order.status)">{{ order.status }}</span>
              </td>
            </tr>
            <tr v-if="!loading && !(data.recent_orders || []).length">
              <td colspan="4" class="empty">No repair orders recorded yet.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="panel">
      <div class="panel-head">
        <div>
          <small>WORKFORCE STATUS</small>
          <h3 class="flex items-center gap-1.5">
            <UserCheck class="w-4 h-4 text-emerald-600" /> Staff &amp; Mechanic Availability
          </h3>
        </div>
        <RouterLink to="/employees">Manage →</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>STAFF / MECHANIC</th>
              <th>JOBS</th>
              <th>STATUS</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="emp in (data.staff_availability || []).slice(0, 8)" :key="emp.id">
              <td>
                <b>{{ emp.full_name }}</b>
                <small>{{ emp.position }}</small>
              </td>
              <td>{{ emp.active_jobs }}</td>
              <td>
                <span class="badge" :class="statusClass(emp.availability)">
                  {{ emp.availability }}
                </span>
              </td>
            </tr>
            <tr v-if="!loading && !(data.staff_availability || []).length">
              <td colspan="3" class="empty">No staff profiles found.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>
  </div>
</template>
