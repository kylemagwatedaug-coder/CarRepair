<script setup>
import { computed, onMounted, ref } from 'vue'
import {
  CalendarCheck,
  UserPlus,
  Clock,
  Wrench,
  CarFront,
  CheckCircle2,
  ArrowRight,
  LogIn,
  LogOut,
  Wallet,
  CalendarDays,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { notify } from '@/services/toast'

const auth = useAuthStore()
const loading = ref(true)
const actionBusyId = ref(null)
const error = ref('')
const notice = ref('')
const checkoutTarget = ref(null)

const data = ref({
  todays_appointments_count: 0,
  todays_walk_ins_count: 0,
  pending_requests_count: 0,
  active_repairs_count: 0,
  vehicles_in_shop_count: 0,
  awaiting_pickup_count: 0,
  available_mechanics: 0,
  todays_appointments: [],
  pending_requests: [],
  vehicles_in_shop: [],
  awaiting_pickup: [],
})

const canProcessPayments = computed(() => Boolean(auth.permissions?.can_process_payments))

const statCards = computed(() => [
  { label: "Today's Appointments", value: String(data.value.todays_appointments_count || 0), sub: 'Scheduled arrivals today', icon: CalendarCheck },
  { label: "Today's Walk-ins", value: String(data.value.todays_walk_ins_count || 0), sub: 'Walk-in customers today', icon: UserPlus },
  { label: 'Pending Requests', value: String(data.value.pending_requests_count || 0), sub: 'Awaiting confirmation or approval', icon: Clock },
  { label: 'Active Repair Orders', value: String(data.value.active_repairs_count || 0), sub: 'Open workshop orders', icon: Wrench },
  { label: 'Vehicles in Shop', value: String(data.value.vehicles_in_shop_count || 0), sub: 'Currently in service bays', icon: CarFront },
  { label: 'Awaiting Pickup', value: String(data.value.awaiting_pickup_count || 0), sub: 'Ready for customer check-out', icon: CheckCircle2 },
  { label: 'Available Mechanics', value: String(data.value.available_mechanics || 0), sub: 'Active mechanics without open work', icon: UserPlus },
])

function statusClass(status) {
  if (['Completed', 'Confirmed'].includes(status)) return 'good'
  if (['Waiting Approval', 'Pending'].includes(status)) return 'warn'
  if (['Quality Check', 'Ready for Pickup', 'In Progress', 'Diagnosing'].includes(status)) return 'blue'
  if (status === 'Cancelled') return 'muted'
  return ''
}

function formatTime(iso) {
  if (!iso) return 'Walk-in'
  return String(iso).replace('T', ' ').slice(0, 16)
}

async function loadStaffDashboard() {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/reports/dashboard')
    data.value = { ...data.value, ...res.data }
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load reception dashboard.')
  } finally {
    loading.value = false
  }
}

async function handleCheckIn(order) {
  actionBusyId.value = order.id
  error.value = ''
  notice.value = ''
  try {
    const { data: res } = await api.post(`/repair-orders/${order.id}/check-in`)
    notice.value = `RO-${String(order.id).padStart(4, '0')} checked in (${res.data.status}).`
    notify(notice.value, 'success')
    await loadStaffDashboard()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to check in vehicle.')
    notify(error.value, 'error')
  } finally {
    actionBusyId.value = null
  }
}

async function handleCheckOut(order) {
  checkoutTarget.value = order
}

async function confirmCheckOut() {
  const order = checkoutTarget.value
  if (!order) return
  actionBusyId.value = order.id
  error.value = ''
  notice.value = ''
  try {
    await api.post(`/repair-orders/${order.id}/check-out`)
    checkoutTarget.value = null
    notice.value = `RO-${String(order.id).padStart(4, '0')} checked out and marked Completed.`
    notify(notice.value, 'success')
    await loadStaffDashboard()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to check out vehicle.')
    notify(error.value, 'error')
  } finally {
    actionBusyId.value = null
  }
}

onMounted(loadStaffDashboard)
</script>

<template>
  <div v-if="error" class="alert-banner">
    <span>{{ error }}</span>
    <button type="button" class="outline" @click="loadStaffDashboard">Retry</button>
  </div>
  <ConfirmDialog
    :open="!!checkoutTarget"
    title="Release this vehicle?"
    :message="checkoutTarget ? `Confirm the vehicle release for RO-${String(checkoutTarget.id).padStart(4, '0')}? This will complete the repair order.` : ''"
    confirm-label="Release vehicle"
    :busy="!!actionBusyId"
    @cancel="checkoutTarget = null"
    @confirm="confirmCheckOut"
  />
  <div v-if="notice" class="success-banner mb-4">{{ notice }}</div>

  <!-- Staff / Receptionist Front Desk Hero -->
  <div class="hero">
    <div class="hero-copy">
      <small>● RECEPTION &amp; FRONT DESK</small>
      <h2>
        Fast check-ins &amp;<br />
        <em>smooth customer flow.</em>
      </h2>
      <p>
        Register new and walk-in customers, confirm online appointments, check vehicles in and out, and track live repair progress.
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink to="/customers" class="primary">
          <UserPlus class="w-4 h-4" /> Register Customer / Walk-In
        </RouterLink>
        <RouterLink
          to="/repairs"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #fff; border-color: rgba(255, 255, 255, 0.22);"
        >
          Manage Appointments &amp; Orders <ArrowRight class="w-3.5 h-3.5" />
        </RouterLink>
        <RouterLink
          v-if="canProcessPayments"
          to="/sales"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #fff; border-color: rgba(255, 255, 255, 0.22);"
        >
          <Wallet class="w-3.5 h-3.5" /> Payments
        </RouterLink>
      </div>
    </div>

    <div class="hero-art">
      <div class="car-shape">FRONT<br />DESK</div>
      <div class="hero-tag">
        RECEPTION PORTAL<br />
        <b>{{ auth.roleLabel.toUpperCase() }}</b>
      </div>
    </div>
  </div>

  <div class="section-title">
    <div>
      <small>TODAY'S DESK SUMMARY</small>
      <h2>Front Desk &amp; Shop Floor Status</h2>
    </div>
    <span class="period">
      <CalendarDays />
      {{ loading ? 'Refreshing...' : 'Live reception queue' }}
    </span>
  </div>

  <!-- 6 Reception KPIs -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5 mb-5">
    <article v-for="card in statCards" :key="card.label" class="stat">
      <div>
        {{ card.label }}
        <span><component :is="card.icon" /></span>
      </div>
      <strong>{{ card.value }}</strong>
      <small>{{ card.sub }}</small>
    </article>
  </div>

  <!-- Today's Appointments + Vehicles Awaiting Pickup -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <article class="panel">
      <div class="panel-head">
        <div>
          <small>TODAY'S SCHEDULE</small>
          <h3>Today's Appointments &amp; Check-In</h3>
        </div>
        <RouterLink to="/repairs">All appointments →</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / CUSTOMER</th>
              <th>VEHICLE / TIME</th>
              <th>STATUS</th>
              <th>ACTION</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in data.todays_appointments || []" :key="order.id">
              <td>
                <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
                <small>{{ order.customer?.full_name || '—' }}</small>
              </td>
              <td>
                <b>{{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model}` : '—' }}</b>
                <small>{{ order.vehicle?.plate_no }} · {{ formatTime(order.appointment_at) }}</small>
              </td>
              <td><span class="badge" :class="statusClass(order.status)">{{ order.status }}</span></td>
              <td>
                <button
                  v-if="['Pending', 'Confirmed'].includes(order.status)"
                  type="button"
                  class="icon-btn"
                  style="border-color: #2563eb; color: #1d4ed8; background: #eff6ff;"
                  :disabled="actionBusyId === order.id"
                  @click="handleCheckIn(order)"
                >
                  <LogIn class="w-3.5 h-3.5" /> Check In
                </button>
                <span v-else class="text-xs text-slate-400">Checked in</span>
              </td>
            </tr>
            <tr v-if="!loading && !(data.todays_appointments || []).length">
              <td colspan="4" class="empty">No appointments scheduled for today.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="panel">
      <div class="panel-head">
        <div>
          <small>CUSTOMER RELEASE</small>
          <h3>Completed Repairs Awaiting Pickup</h3>
        </div>
        <span class="badge good">{{ (data.awaiting_pickup || []).length }} ready</span>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / CUSTOMER</th>
              <th>VEHICLE</th>
              <th>MECHANIC</th>
              <th>CHECK-OUT</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in data.awaiting_pickup || []" :key="order.id">
              <td>
                <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
                <small>{{ order.customer?.full_name || '—' }}</small>
              </td>
              <td>
                <b>{{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model}` : '—' }}</b>
                <small>{{ order.vehicle?.plate_no }}</small>
              </td>
              <td>{{ order.mechanic?.full_name || 'Workshop Team' }}</td>
              <td>
                <button
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  :disabled="actionBusyId === order.id"
                  @click="handleCheckOut(order)"
                >
                  <LogOut class="w-3.5 h-3.5" /> Check Out
                </button>
              </td>
            </tr>
            <tr v-if="!loading && !(data.awaiting_pickup || []).length">
              <td colspan="4" class="empty">No vehicles waiting for pickup right now.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>
  </div>

  <!-- Vehicles Currently in Shop + Pending Customer Requests -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <article class="panel">
      <div class="panel-head">
        <div>
          <small>LIVE SHOP FLOOR</small>
          <h3>Vehicles Currently in the Shop</h3>
        </div>
        <RouterLink to="/repairs">Track progress →</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / VEHICLE</th>
              <th>MECHANIC</th>
              <th>PROGRESS / NOTES</th>
              <th>STATUS</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in data.vehicles_in_shop || []" :key="order.id">
              <td>
                <b>RO-{{ String(order.id).padStart(4, '0') }} · {{ order.vehicle?.plate_no }}</b>
                <small>{{ order.customer?.full_name }} · {{ order.vehicle?.make }} {{ order.vehicle?.model }}</small>
              </td>
              <td>{{ order.mechanic?.full_name || 'Unassigned' }}</td>
              <td>
                <b>{{ order.recommended_services ? 'Additional work recommended' : (order.diagnosis || 'In bay') }}</b>
                <small>{{ order.recommended_services || order.notes || '—' }}</small>
              </td>
              <td><span class="badge" :class="statusClass(order.status)">{{ order.status }}</span></td>
            </tr>
            <tr v-if="!loading && !(data.vehicles_in_shop || []).length">
              <td colspan="4" class="empty">No vehicles currently inside service bays.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <article class="panel">
      <div class="panel-head">
        <div>
          <small>ACTION REQUIRED</small>
          <h3>Pending Requests &amp; Approvals</h3>
        </div>
        <RouterLink to="/repairs">Confirm bookings →</RouterLink>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ORDER / CUSTOMER</th>
              <th>SCHEDULE</th>
              <th>STATUS</th>
              <th>CHECK IN</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in data.pending_requests || []" :key="order.id">
              <td>
                <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
                <small>{{ order.customer?.full_name }} · {{ order.vehicle?.plate_no }}</small>
              </td>
              <td>{{ formatTime(order.appointment_at) }}</td>
              <td><span class="badge" :class="statusClass(order.status)">{{ order.status }}</span></td>
              <td>
                <button
                  v-if="order.status === 'Pending'"
                  type="button"
                  class="icon-btn"
                  :disabled="actionBusyId === order.id"
                  @click="handleCheckIn(order)"
                >
                  <LogIn class="w-3.5 h-3.5" /> Check In
                </button>
                <RouterLink v-else to="/repairs" class="icon-btn">Review</RouterLink>
              </td>
            </tr>
            <tr v-if="!loading && !(data.pending_requests || []).length">
              <td colspan="4" class="empty">No pending customer requests right now.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>
  </div>
</template>
