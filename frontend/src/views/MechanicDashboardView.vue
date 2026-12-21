<script setup>
import { computed, onMounted, ref } from 'vue'
import {
  Wrench,
  Clock,
  CheckCircle2,
  CalendarDays,
  AlertTriangle,
  ClipboardList,
  Play,
  ClipboardCheck,
  ShieldCheck,
  ArrowRight,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const loading = ref(true)
const busyId = ref(null)
const error = ref('')
const notice = ref('')

const data = ref({
  assigned_total: 0,
  pending_repairs: 0,
  ongoing_repairs: 0,
  completed_tasks: 0,
  todays_schedule_count: 0,
  priority_tasks_count: 0,
  todays_schedule: [],
  priority_tasks: [],
  active_queue: [],
})

const statCards = computed(() => [
  { label: 'My Assigned Orders', value: String(data.value.assigned_total || 0), sub: 'Active repair queue', icon: ClipboardList },
  { label: 'Pending Repairs', value: String(data.value.pending_repairs || 0), sub: 'Waiting to start', icon: Clock },
  { label: 'Ongoing Repairs', value: String(data.value.ongoing_repairs || 0), sub: 'Diagnosing / In progress', icon: Wrench },
  { label: 'Completed Repair Tasks', value: String(data.value.completed_tasks || 0), sub: 'Ready for pickup / finished', icon: CheckCircle2 },
  { label: "Today's Schedule", value: String(data.value.todays_schedule_count || 0), sub: 'Scheduled or active today', icon: CalendarDays },
  { label: 'Priority Tasks', value: String(data.value.priority_tasks_count || 0), sub: 'High & urgent assignments', icon: AlertTriangle },
])

function statusClass(status) {
  if (['Completed', 'Confirmed'].includes(status)) return 'good'
  if (['Waiting Approval', 'Pending'].includes(status)) return 'warn'
  if (['Quality Check', 'Ready for Pickup', 'In Progress', 'Diagnosing'].includes(status)) return 'blue'
  return ''
}

function priorityClass(priority) {
  if (priority === 'Urgent') return 'bg-rose-100 text-rose-800 border-rose-200'
  if (priority === 'High') return 'bg-amber-100 text-amber-800 border-amber-200'
  return 'bg-slate-100 text-slate-600 border-slate-200'
}

async function loadMechanicDashboard() {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/reports/dashboard')
    data.value = { ...data.value, ...res.data }
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load mechanic workbench summary.')
  } finally {
    loading.value = false
  }
}

async function quickUpdateStatus(order, nextStatus) {
  busyId.value = order.id
  error.value = ''
  notice.value = ''
  try {
    await api.patch(`/repair-orders/${order.id}/status`, { status: nextStatus })
    notice.value = `RO-${String(order.id).padStart(4, '0')} updated to ${nextStatus}.`
    await loadMechanicDashboard()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to update repair status.')
  } finally {
    busyId.value = null
  }
}

onMounted(loadMechanicDashboard)
</script>

<template>
  <div v-if="error" class="alert-banner">
    <span>{{ error }}</span>
    <button type="button" class="outline" @click="loadMechanicDashboard">Retry</button>
  </div>
  <div v-if="notice" class="success-banner mb-4">{{ notice }}</div>

  <!-- Mechanic Bay Hero -->
  <div class="hero">
    <div class="hero-copy">
      <small>● MECHANIC BAY WORKBENCH</small>
      <h2>
        Focus on the bay,<br />
        <em>deliver precision repairs.</em>
      </h2>
      <p>
        View your assigned vehicles, inspect reported problems, record diagnosis notes, request spare parts, and submit completed work for quality check.
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink to="/mechanic/repairs?tab=orders" class="primary">
          My Repair Orders <ArrowRight />
        </RouterLink>
        <RouterLink
          to="/mechanic/repairs?tab=inspection"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #fff; border-color: rgba(255, 255, 255, 0.22);"
        >
          <ClipboardCheck class="w-3.5 h-3.5" /> Vehicle Inspection
        </RouterLink>
        <RouterLink
          to="/mechanic/repairs?tab=history"
          class="outline"
          style="background: rgba(255, 255, 255, 0.1); color: #fff; border-color: rgba(255, 255, 255, 0.22);"
        >
          Repair History
        </RouterLink>
      </div>
    </div>

    <div class="hero-art">
      <div class="car-shape">BAY<br />OPS</div>
      <div class="hero-tag">
        CERTIFIED MECHANIC<br />
        <b>{{ (auth.user?.employee?.position || 'WORKSHOP TECH').toUpperCase() }}</b>
      </div>
    </div>
  </div>

  <div class="section-title">
    <div>
      <small>MY WORKLOAD</small>
      <h2>Assigned Repairs &amp; Schedule</h2>
    </div>
    <span class="period">
      <CalendarDays />
      {{ loading ? 'Syncing bay queue...' : `Technician: ${auth.user?.name}` }}
    </span>
  </div>

  <!-- 6 Mechanic KPIs -->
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

  <!-- Priority Repair Tasks Spotlight -->
  <article v-if="(data.priority_tasks || []).length" class="panel p-4 mb-4 border-rose-200 bg-rose-50/40">
    <div class="flex items-center justify-between gap-2 mb-3">
      <div class="flex items-center gap-2">
        <AlertTriangle class="w-4 h-4 text-rose-600" />
        <h3 class="m-0 text-sm font-extrabold text-rose-900">Priority Repair Tasks</h3>
      </div>
      <span class="badge">{{ data.priority_tasks.length }} high priority</span>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
      <div
        v-for="task in data.priority_tasks"
        :key="task.id"
        class="rounded-xl border border-rose-200 bg-white p-3 flex items-center justify-between gap-3"
      >
        <div>
          <div class="flex items-center gap-2">
            <strong class="text-xs text-slate-900">RO-{{ String(task.id).padStart(4, '0') }}</strong>
            <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold" :class="priorityClass(task.priority)">
              {{ task.priority }}
            </span>
            <span class="badge" :class="statusClass(task.status)">{{ task.status }}</span>
          </div>
          <div class="text-xs font-bold text-slate-800 mt-1">
            {{ task.vehicle?.make }} {{ task.vehicle?.model }} ({{ task.vehicle?.plate_no }})
          </div>
          <small class="text-slate-500">{{ task.notes || task.diagnosis || 'Check inspection details' }}</small>
        </div>
        <RouterLink :to="`/mechanic/repairs?tab=inspection&order=${task.id}`" class="outline shrink-0">
          Inspect →
        </RouterLink>
      </div>
    </div>
  </article>

  <!-- Active Assigned Repair Orders Queue -->
  <article class="panel">
    <div class="panel-head">
      <div>
        <small>ASSIGNED BAY QUEUE</small>
        <h3>My Active Repair Orders</h3>
      </div>
      <RouterLink to="/mechanic/repairs?tab=orders">Open full workbench →</RouterLink>
    </div>

    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>ORDER / PRIORITY</th>
            <th>VEHICLE &amp; CUSTOMER</th>
            <th>REQUESTED SERVICES &amp; PROBLEM</th>
            <th>STATUS</th>
            <th>QUICK ACTIONS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="order in data.active_queue || []" :key="order.id">
            <td>
              <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
              <span
                class="mt-1 inline-block rounded-full border px-2 py-0.5 text-[10px] font-bold"
                :class="priorityClass(order.priority || 'Normal')"
              >
                {{ order.priority || 'Normal' }}
              </span>
            </td>
            <td>
              <b>{{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model} ${order.vehicle.year || ''}` : '—' }}</b>
              <small>{{ order.vehicle?.plate_no }} · {{ order.customer?.full_name || 'Customer' }}</small>
            </td>
            <td>
              <b>{{ (order.services || []).map((s) => s.name).join(', ') || 'General Inspection' }}</b>
              <small>{{ order.notes || order.diagnosis || 'No reported notes yet' }}</small>
            </td>
            <td><span class="badge" :class="statusClass(order.status)">{{ order.status }}</span></td>
            <td>
              <div class="row-actions">
                <button
                  v-if="['Pending', 'Confirmed', 'Diagnosing'].includes(order.status)"
                  type="button"
                  class="icon-btn"
                  style="border-color: #2563eb; color: #1d4ed8; background: #eff6ff;"
                  :disabled="busyId === order.id"
                  @click="quickUpdateStatus(order, 'In Progress')"
                >
                  <Play class="w-3.5 h-3.5" /> Start Repair
                </button>
                <RouterLink
                  :to="`/mechanic/repairs?tab=inspection&order=${order.id}`"
                  class="icon-btn"
                >
                  <ClipboardCheck class="w-3.5 h-3.5" /> Inspect
                </RouterLink>
                <button
                  v-if="order.status === 'In Progress'"
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  :disabled="busyId === order.id"
                  @click="quickUpdateStatus(order, 'Quality Check')"
                >
                  <ShieldCheck class="w-3.5 h-3.5" /> Quality Check
                </button>
              </div>
            </td>
          </tr>
          <tr v-if="!loading && !(data.active_queue || []).length">
            <td colspan="5" class="empty">No active repair orders are currently assigned to you.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>
</template>
