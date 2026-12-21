<script setup>
import { computed, onMounted, ref } from 'vue'
import { Download, Printer, TrendingUp, Wrench, UserCheck } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { formatCurrency, formatDate, REPAIR_STATUSES } from '@/config/modules'

const auth = useAuthStore()
const canViewSales = computed(() => Boolean(auth.permissions?.can_view_financial_reports))
const canViewRepairs = computed(() => Boolean(auth.permissions?.can_view_repair_reports))
const canViewInventory = computed(() => Boolean(auth.permissions?.can_view_inventory_reports))
const activeTab = ref(canViewSales.value ? 'analytics' : (canViewRepairs.value ? 'repairs' : 'inventory'))
const loading = ref(false)
const error = ref('')

const today = new Date().toISOString().slice(0, 10)
const monthStart = `${today.slice(0, 8)}01`
const fromDate = ref(monthStart)
const toDate = ref(today)
const statusFilter = ref('')

const salesReport = ref({ payments: 0, invoices: 0, records: { data: [] } })
const repairsReport = ref({ data: [] })
const inventoryReport = ref({ low_stock: [], total_parts: 0 })
const analyticsReport = ref({
  from: monthStart,
  to: today,
  total_revenue: 0,
  revenue_trend: [],
  top_services: [],
  mechanic_productivity: [],
})

const hoveredPointIndex = ref(null)

const trendPoints = computed(() => analyticsReport.value.revenue_trend || [])

const maxRevenue = computed(() => {
  const maxVal = Math.max(0, ...trendPoints.value.map((d) => Number(d.revenue || 0)))
  return maxVal > 0 ? maxVal : 1000
})

const peakDay = computed(() => {
  if (!trendPoints.value.length) return null
  return trendPoints.value.reduce((best, cur) =>
    Number(cur.revenue || 0) > Number(best.revenue || 0) ? cur : best
  )
})

const averageDailyRevenue = computed(() => {
  if (!trendPoints.value.length) return 0
  return Number(analyticsReport.value.total_revenue || 0) / trendPoints.value.length
})

const chartCoords = computed(() => {
  const list = trendPoints.value
  if (!list.length) return []
  const width = 680
  const height = 190
  const padX = 24
  const padTop = 18
  const padBottom = 26
  const usableW = width - padX * 2
  const usableH = height - padTop - padBottom

  return list.map((item, idx) => {
    const x = list.length === 1 ? width / 2 : padX + (idx / (list.length - 1)) * usableW
    const ratio = Number(item.revenue || 0) / maxRevenue.value
    const y = padTop + usableH - ratio * usableH
    return { ...item, x, y, idx }
  })
})

const linePath = computed(() => {
  if (!chartCoords.value.length) return ''
  return chartCoords.value
    .map((pt, idx) => `${idx === 0 ? 'M' : 'L'} ${pt.x.toFixed(1)} ${pt.y.toFixed(1)}`)
    .join(' ')
})

const areaPath = computed(() => {
  const coords = chartCoords.value
  if (!coords.length) return ''
  const baseline = 190 - 26
  const first = coords[0]
  const last = coords[coords.length - 1]
  return `${linePath.value} L ${last.x.toFixed(1)} ${baseline} L ${first.x.toFixed(1)} ${baseline} Z`
})

const xAxisLabels = computed(() => {
  const coords = chartCoords.value
  if (!coords.length) return []
  if (coords.length <= 7) return coords
  const step = Math.ceil((coords.length - 1) / 6)
  return coords.filter((_, idx) => idx === 0 || idx === coords.length - 1 || idx % step === 0)
})

const maxServiceCount = computed(() =>
  Math.max(1, ...(analyticsReport.value.top_services || []).map((s) => Number(s.count || 0)))
)

const maxMechanicJobs = computed(() =>
  Math.max(1, ...(analyticsReport.value.mechanic_productivity || []).map((m) => Number(m.total_jobs || 0)))
)

async function loadReports() {
  loading.value = true
  error.value = ''
  try {
    const [repairsRes, inventoryRes, analyticsRes, salesRes] = await Promise.all([
      canViewRepairs.value ? api.get('/reports/repairs', { params: { status: statusFilter.value || undefined } }) : Promise.resolve(null),
      canViewInventory.value ? api.get('/reports/inventory') : Promise.resolve(null),
      canViewSales.value ? api.get('/reports/analytics', { params: { from: fromDate.value, to: toDate.value } }) : Promise.resolve(null),
      canViewSales.value ? api.get('/reports/sales', { params: { from: fromDate.value, to: toDate.value } }) : Promise.resolve(null),
    ])

    if (repairsRes) repairsReport.value = repairsRes.data
    if (inventoryRes) inventoryReport.value = inventoryRes.data
    if (analyticsRes) analyticsReport.value = analyticsRes.data
    if (salesRes) salesReport.value = salesRes.data
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load reports.')
  } finally {
    loading.value = false
  }
}

function exportCurrentCsv() {
  const escape = (val) => `"${String(val ?? '').replace(/"/g, '""')}"`
  let headers = []
  let rows = []

  if (activeTab.value === 'analytics') {
    headers = ['Date', 'Payments Count', 'Net Revenue']
    rows = (analyticsReport.value.revenue_trend || []).map((d) => [
      d.date,
      d.payments_count,
      d.revenue,
    ])
  } else if (activeTab.value === 'sales') {
    headers = ['Payment ID', 'Customer', 'Paid At', 'Method', 'Amount']
    rows = (salesReport.value.records?.data || []).map((r) => [
      `PAY-${String(r.id).padStart(4, '0')}`,
      r.invoice?.repair_order?.customer?.full_name || '—',
      formatDate(r.paid_at),
      r.method,
      r.amount,
    ])
  } else if (activeTab.value === 'repairs') {
    headers = ['Order', 'Customer', 'Vehicle', 'Mechanic', 'Status']
    rows = (repairsReport.value.data || []).map((r) => [
      `RO-${String(r.id).padStart(4, '0')}`,
      r.customer?.full_name || '—',
      r.vehicle ? `${r.vehicle.make} ${r.vehicle.model} (${r.vehicle.plate_no})` : '—',
      r.mechanic?.full_name || 'Unassigned',
      r.status,
    ])
  } else {
    headers = ['SKU', 'Part Name', 'Supplier', 'Stock', 'Reorder Level']
    rows = (inventoryReport.value.low_stock || []).map((p) => [
      p.sku,
      p.name,
      p.supplier?.name || '—',
      p.stock_qty,
      p.reorder_level,
    ])
  }

  const csv = [headers.map(escape).join(','), ...rows.map((r) => r.map(escape).join(','))].join('\n')
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `pitstop-${activeTab.value}-report.csv`
  link.click()
  URL.revokeObjectURL(url)
}

function printReport() {
  window.print()
}

onMounted(loadReports)
</script>

<template>
  <div class="module-intro">
    <p class="module-description">Review total sales, repair progress, and low-stock parts.</p>

    <div class="tools">
      <button type="button" class="outline" @click="printReport">
        <Printer />
        Print Report
      </button>
      <button type="button" class="primary" @click="exportCurrentCsv">
        <Download />
        Export report CSV
      </button>
    </div>
  </div>

  <div class="tabs">
    <button
      v-if="canViewSales"
      type="button"
      class="tab-btn"
      :class="{ active: activeTab === 'analytics' }"
      @click="activeTab = 'analytics'"
    >
      Analytics &amp; Charts
    </button>
    <button
      v-if="canViewSales"
      type="button"
      class="tab-btn"
      :class="{ active: activeTab === 'sales' }"
      @click="activeTab = 'sales'"
    >
      Sales Summary
    </button>
    <button
      v-if="canViewRepairs"
      type="button"
      class="tab-btn"
      :class="{ active: activeTab === 'repairs' }"
      @click="activeTab = 'repairs'"
    >
      Repairs Summary
    </button>
    <button
      v-if="canViewInventory"
      type="button"
      class="tab-btn"
      :class="{ active: activeTab === 'inventory' }"
      @click="activeTab = 'inventory'"
    >
      Inventory Summary
    </button>
  </div>

  <div v-if="error" class="alert-banner">
    <span>{{ error }}</span>
    <button type="button" class="outline" @click="loadReports">Retry</button>
  </div>

  <div v-if="activeTab === 'analytics'" class="space-y-4">
    <!-- Revenue Trend Chart -->
    <article class="panel p-5">
      <div class="toolbar mb-4 p-0 border-0">
        <div>
          <div class="flex items-center gap-2">
            <TrendingUp class="w-4 h-4 text-rose-600" />
            <h3>Revenue Trend</h3>
          </div>
          <small>
            Total collected: <strong>{{ formatCurrency(analyticsReport.total_revenue) }}</strong>
            · Daily avg: <strong>{{ formatCurrency(averageDailyRevenue) }}</strong>
            <template v-if="peakDay && peakDay.revenue > 0">
              · Peak: <strong>{{ peakDay.label }} ({{ formatCurrency(peakDay.revenue) }})</strong>
            </template>
          </small>
        </div>
        <div class="tools">
          <input v-model="fromDate" type="date" class="outline" />
          <input v-model="toDate" type="date" class="outline" />
          <button type="button" class="outline" :disabled="loading" @click="loadReports">
            Apply range
          </button>
        </div>
      </div>

      <div v-if="!trendPoints.length" class="empty">No revenue data in the selected range.</div>

      <div v-else class="relative">
        <div class="mb-2 h-9 flex items-center">
          <div
            v-if="hoveredPointIndex !== null && chartCoords[hoveredPointIndex]"
            class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-900 px-3 py-1.5 text-xs text-white shadow-sm"
          >
            <strong>{{ chartCoords[hoveredPointIndex].label }}</strong>
            <span>·</span>
            <span>{{ formatCurrency(chartCoords[hoveredPointIndex].revenue) }}</span>
            <span class="text-slate-300">
              ({{ chartCoords[hoveredPointIndex].payments_count }} payment{{
                chartCoords[hoveredPointIndex].payments_count === 1 ? '' : 's'
              }})
            </span>
          </div>
          <span v-else class="text-[11px] text-slate-400">
            Hover any point on the chart to inspect daily revenue.
          </span>
        </div>

        <svg viewBox="0 0 680 205" class="w-full h-56 overflow-visible">
          <defs>
            <linearGradient id="revAreaGrad" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#dc3f2a" stop-opacity="0.28" />
              <stop offset="100%" stop-color="#dc3f2a" stop-opacity="0.02" />
            </linearGradient>
          </defs>

          <!-- Gridlines -->
          <line
            v-for="step in [0, 0.25, 0.5, 0.75, 1]"
            :key="step"
            x1="24"
            x2="656"
            :y1="18 + (1 - step) * 146"
            :y2="18 + (1 - step) * 146"
            stroke="#e2e8f0"
            stroke-dasharray="4 4"
          />

          <path :d="areaPath" fill="url(#revAreaGrad)" />
          <path
            :d="linePath"
            fill="none"
            stroke="#dc3f2a"
            stroke-width="2.5"
            stroke-linecap="round"
            stroke-linejoin="round"
          />

          <g v-for="pt in chartCoords" :key="pt.date">
            <circle
              :cx="pt.x"
              :cy="pt.y"
              :r="hoveredPointIndex === pt.idx ? 6 : 3.5"
              :fill="hoveredPointIndex === pt.idx ? '#0f172a' : '#dc3f2a'"
              stroke="#ffffff"
              stroke-width="1.5"
              class="pointer-events-none transition-all"
            />
            <circle
              :cx="pt.x"
              :cy="pt.y"
              r="12"
              fill="transparent"
              class="cursor-pointer"
              @mouseenter="hoveredPointIndex = pt.idx"
              @mouseleave="hoveredPointIndex = null"
            />
          </g>

          <g v-for="lbl in xAxisLabels" :key="`lbl-${lbl.date}`">
            <text
              :x="lbl.x"
              y="188"
              text-anchor="middle"
              fill="#64748b"
              font-size="10"
              font-weight="600"
            >
              {{ lbl.label }}
            </text>
          </g>
        </svg>
      </div>
    </article>

    <!-- Bottom 2-Column Analytics -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <!-- Most Availed Services -->
      <article class="panel p-5">
        <div class="flex items-center justify-between gap-2 mb-4">
          <div>
            <div class="flex items-center gap-2">
              <Wrench class="w-4 h-4 text-rose-600" />
              <h3 class="m-0">Most Availed Services</h3>
            </div>
            <small class="text-slate-500">Top workshop services by repair bookings</small>
          </div>
        </div>

        <div v-if="!(analyticsReport.top_services || []).length" class="empty">
          No service bookings recorded yet.
        </div>

        <div v-else class="space-y-3">
          <div
            v-for="(svc, idx) in analyticsReport.top_services"
            :key="svc.id"
            class="space-y-1.5"
          >
            <div class="flex items-center justify-between gap-2 text-xs">
              <span class="font-bold text-slate-800">
                {{ idx + 1 }}. {{ svc.name }}
              </span>
              <span class="text-slate-600 font-semibold">
                {{ svc.count }} job{{ svc.count === 1 ? '' : 's' }} · {{ formatCurrency(svc.revenue) }}
              </span>
            </div>
            <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
              <div
                class="h-full rounded-full transition-all duration-500"
                :class="idx === 0 ? 'bg-rose-600' : 'bg-slate-800'"
                :style="{ width: `${Math.max(8, (svc.count / maxServiceCount) * 100)}%` }"
              />
            </div>
          </div>
        </div>
      </article>

      <!-- Completed Jobs per Mechanic -->
      <article class="panel p-5">
        <div class="flex items-center justify-between gap-2 mb-4">
          <div>
            <div class="flex items-center gap-2">
              <UserCheck class="w-4 h-4 text-emerald-600" />
              <h3 class="m-0">Mechanic Productivity</h3>
            </div>
            <small class="text-slate-500">Completed vs active assigned repair orders</small>
          </div>
          <div class="flex items-center gap-3 text-[11px] font-semibold text-slate-600">
            <span class="inline-flex items-center gap-1">
              <span class="inline-block w-2.5 h-2.5 rounded-sm bg-emerald-600" /> Completed
            </span>
            <span class="inline-flex items-center gap-1">
              <span class="inline-block w-2.5 h-2.5 rounded-sm bg-amber-400" /> Active
            </span>
          </div>
        </div>

        <div v-if="!(analyticsReport.mechanic_productivity || []).length" class="empty">
          No mechanic assignments recorded yet.
        </div>

        <div v-else class="space-y-3.5">
          <div
            v-for="mech in analyticsReport.mechanic_productivity"
            :key="mech.id"
            class="space-y-1.5"
          >
            <div class="flex items-center justify-between gap-2 text-xs">
              <div>
                <span class="font-bold text-slate-800">{{ mech.name }}</span>
                <span class="text-slate-400 ml-1">({{ mech.position }})</span>
              </div>
              <span class="text-slate-600 font-semibold">
                {{ mech.completed_jobs }} done · {{ mech.active_jobs }} active ·
                {{ formatCurrency(mech.completed_revenue) }}
              </span>
            </div>
            <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden flex">
              <div
                v-if="mech.completed_jobs > 0"
                class="h-full bg-emerald-600 transition-all duration-500"
                :style="{ width: `${(mech.completed_jobs / maxMechanicJobs) * 100}%` }"
              />
              <div
                v-if="mech.active_jobs > 0"
                class="h-full bg-amber-400 transition-all duration-500"
                :style="{ width: `${(mech.active_jobs / maxMechanicJobs) * 100}%` }"
              />
            </div>
          </div>
        </div>
      </article>
    </div>
  </div>

  <article v-else-if="activeTab === 'sales'" class="panel">
    <div class="toolbar">
      <div>
        <h3>Sales Report</h3>
        <small>
          Collected: {{ formatCurrency(salesReport.payments) }} · Invoices issued:
          {{ salesReport.invoices }}
        </small>
      </div>
      <div class="tools">
        <input v-model="fromDate" type="date" class="outline" />
        <input v-model="toDate" type="date" class="outline" />
        <button type="button" class="outline" :disabled="loading" @click="loadReports">
          Apply range
        </button>
      </div>
    </div>

    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>PAYMENT</th>
            <th>CUSTOMER</th>
            <th>PAID DATE</th>
            <th>METHOD</th>
            <th>AMOUNT</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="rec in salesReport.records?.data || []" :key="rec.id">
            <td><b>PAY-{{ String(rec.id).padStart(4, '0') }}</b></td>
            <td>{{ rec.invoice?.repair_order?.customer?.full_name || '—' }}</td>
            <td>{{ formatDate(rec.paid_at) }}</td>
            <td>{{ rec.method }}</td>
            <td><b>{{ formatCurrency(rec.amount) }}</b></td>
          </tr>
          <tr v-if="!loading && !(salesReport.records?.data || []).length">
            <td colspan="5" class="empty">No payments recorded in this date range.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>

  <article v-else-if="activeTab === 'repairs'" class="panel">
    <div class="toolbar">
      <div>
        <h3>Repairs Report</h3>
        <small>{{ (repairsReport.data || []).length }} matching orders</small>
      </div>
      <div class="tools">
        <select v-model="statusFilter" class="outline" @change="loadReports">
          <option value="">All statuses</option>
          <option v-for="s in REPAIR_STATUSES" :key="s" :value="s">{{ s }}</option>
        </select>
      </div>
    </div>

    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>ORDER</th>
            <th>CUSTOMER</th>
            <th>VEHICLE</th>
            <th>MECHANIC</th>
            <th>STATUS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="ro in repairsReport.data || []" :key="ro.id">
            <td><b>RO-{{ String(ro.id).padStart(4, '0') }}</b></td>
            <td>{{ ro.customer?.full_name || '—' }}</td>
            <td>{{ ro.vehicle ? `${ro.vehicle.make} ${ro.vehicle.model}` : '—' }}</td>
            <td>{{ ro.mechanic?.full_name || 'Unassigned' }}</td>
            <td><span class="badge">{{ ro.status }}</span></td>
          </tr>
          <tr v-if="!loading && !(repairsReport.data || []).length">
            <td colspan="5" class="empty">No repair orders match the selected filter.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>

  <article v-else class="panel">
    <div class="toolbar">
      <div>
        <h3>Low-Stock Inventory Report</h3>
        <small>
          {{ (inventoryReport.low_stock || []).length }} parts at or below reorder level ({{
            inventoryReport.total_parts
          }}
          total parts)
        </small>
      </div>
    </div>

    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>PART CODE</th>
            <th>PART</th>
            <th>SUPPLIER</th>
            <th>IN STOCK</th>
            <th>REORDER LEVEL</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="part in inventoryReport.low_stock || []" :key="part.id">
            <td><b>{{ part.sku }}</b></td>
            <td>{{ part.name }}</td>
            <td>{{ part.supplier?.name || '—' }}</td>
            <td><span class="badge">{{ part.stock_qty }}</span></td>
            <td>{{ part.reorder_level }}</td>
          </tr>
          <tr v-if="!loading && !(inventoryReport.low_stock || []).length">
            <td colspan="5" class="empty">No low-stock items at this time.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>

  <!-- Printable Management Report Sheet (visible on print / Save as PDF) -->
  <section class="print-report-sheet hidden bg-white text-slate-900 space-y-5">
    <div class="flex items-start justify-between border-b-2 border-slate-900 pb-3">
      <div>
        <div class="text-[11px] font-bold tracking-widest uppercase text-rose-600">
          CarRepair Auto Service Center
        </div>
        <h2 class="text-xl font-extrabold m-0 mt-0.5">Workshop Management &amp; Operations Report</h2>
        <div class="text-xs text-slate-500 mt-1">
          Period: {{ fromDate }} to {{ toDate }} · Prepared by {{ auth.user?.name || 'Workshop Staff' }}
        </div>
      </div>
      <div class="text-right text-xs text-slate-600">
        <div><strong>Generated:</strong> {{ today }}</div>
        <div><strong>Role:</strong> {{ auth.user?.role || 'staff' }}</div>
      </div>
    </div>

    <div v-if="canViewSales" class="space-y-4">
      <div class="grid grid-cols-4 gap-3 text-xs">
        <div class="border border-slate-200 rounded-lg p-3">
          <div class="text-slate-500">Collected Sales</div>
          <strong class="text-base">{{ formatCurrency(analyticsReport.total_revenue) }}</strong>
        </div>
        <div class="border border-slate-200 rounded-lg p-3">
          <div class="text-slate-500">Recorded Payments</div>
          <strong class="text-base">{{ formatCurrency(salesReport.payments) }}</strong>
        </div>
        <div class="border border-slate-200 rounded-lg p-3">
          <div class="text-slate-500">Invoices Total</div>
          <strong class="text-base">{{ formatCurrency(salesReport.invoices) }}</strong>
        </div>
        <div class="border border-slate-200 rounded-lg p-3">
          <div class="text-slate-500">Daily Average</div>
          <strong class="text-base">{{ formatCurrency(averageDailyRevenue) }}</strong>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-4 text-xs">
        <div>
          <h4 class="font-bold uppercase tracking-wider text-[11px] text-slate-600 mb-1.5">Top Availed Services</h4>
          <table class="w-full border border-slate-200">
            <thead>
              <tr>
                <th>SERVICE</th>
                <th>JOBS</th>
                <th>REVENUE</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="svc in analyticsReport.top_services || []" :key="`p-svc-${svc.id}`">
                <td>{{ svc.name }}</td>
                <td>{{ svc.count }}</td>
                <td>{{ formatCurrency(svc.revenue) }}</td>
              </tr>
              <tr v-if="!(analyticsReport.top_services || []).length">
                <td colspan="3">No service data in selected range.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div>
          <h4 class="font-bold uppercase tracking-wider text-[11px] text-slate-600 mb-1.5">Mechanic Productivity</h4>
          <table class="w-full border border-slate-200">
            <thead>
              <tr>
                <th>MECHANIC</th>
                <th>DONE / TOTAL</th>
                <th>LABOR</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="mech in analyticsReport.mechanic_productivity || []" :key="`p-mech-${mech.id}`">
                <td>{{ mech.name }}</td>
                <td>{{ mech.completed_jobs }} / {{ mech.total_jobs }}</td>
                <td>{{ formatCurrency(mech.labor_revenue) }}</td>
              </tr>
              <tr v-if="!(analyticsReport.mechanic_productivity || []).length">
                <td colspan="3">No mechanic assignments yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div>
      <h4 class="font-bold uppercase tracking-wider text-[11px] text-slate-600 mb-1.5">
        Repair Orders Summary ({{ (repairsReport.data || []).length }})
      </h4>
      <table class="w-full border border-slate-200 text-xs">
        <thead>
          <tr>
            <th>ORDER</th>
            <th>CUSTOMER</th>
            <th>VEHICLE</th>
            <th>MECHANIC</th>
            <th>STATUS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="ro in (repairsReport.data || []).slice(0, 25)" :key="`p-ro-${ro.id}`">
            <td><strong>RO-{{ String(ro.id).padStart(4, '0') }}</strong></td>
            <td>{{ ro.customer?.full_name || '—' }}</td>
            <td>{{ ro.vehicle ? `${ro.vehicle.make} ${ro.vehicle.model}` : '—' }}</td>
            <td>{{ ro.mechanic?.full_name || 'Unassigned' }}</td>
            <td>{{ ro.status }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div>
      <h4 class="font-bold uppercase tracking-wider text-[11px] text-slate-600 mb-1.5">
        Low-Stock Inventory Alert ({{ (inventoryReport.low_stock || []).length }} / {{ inventoryReport.total_parts }} parts)
      </h4>
      <table class="w-full border border-slate-200 text-xs">
        <thead>
          <tr>
            <th>SKU</th>
            <th>PART</th>
            <th>IN STOCK</th>
            <th>REORDER LEVEL</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="part in inventoryReport.low_stock || []" :key="`p-part-${part.id}`">
            <td>{{ part.sku }}</td>
            <td>{{ part.name }}</td>
            <td>{{ part.stock_qty }}</td>
            <td>{{ part.reorder_level }}</td>
          </tr>
          <tr v-if="!(inventoryReport.low_stock || []).length">
            <td colspan="4">All inventory stock levels are above reorder thresholds.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="grid grid-cols-2 gap-10 pt-8 text-xs text-slate-600">
      <div>
        <div class="h-8 border-b border-slate-400" />
        <div class="mt-1 font-semibold text-slate-800">Prepared by</div>
        <div>{{ auth.user?.name || 'Workshop Staff' }}</div>
      </div>
      <div>
        <div class="h-8 border-b border-slate-400" />
        <div class="mt-1 font-semibold text-slate-800">Approved by / Manager</div>
        <div>CarRepair Auto Service Center</div>
      </div>
    </div>
  </section>
</template>
