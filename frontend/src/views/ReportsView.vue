<script setup>
import { onMounted, ref } from 'vue'
import { Download } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency, formatDate, REPAIR_STATUSES } from '@/config/modules'

const activeTab = ref('sales')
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

async function loadReports() {
  loading.value = true
  error.value = ''
  try {
    const [salesRes, repairsRes, inventoryRes] = await Promise.all([
      api.get('/reports/sales', { params: { from: fromDate.value, to: toDate.value } }),
      api.get('/reports/repairs', { params: { status: statusFilter.value || undefined } }),
      api.get('/reports/inventory'),
    ])

    salesReport.value = salesRes.data
    repairsReport.value = repairsRes.data
    inventoryReport.value = inventoryRes.data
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

  if (activeTab.value === 'sales') {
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
  link.download = `carrepair-${activeTab.value}-report.csv`
  link.click()
  URL.revokeObjectURL(url)
}

onMounted(loadReports)
</script>

<template>
  <div class="module-intro">
    <div>
      <small>CARREPAIR MODULE</small>
      <h2>Reports & Analytics</h2>
      <p>Review sales collections, repair order throughput, and low-stock inventory summaries.</p>
    </div>

    <button type="button" class="primary" @click="exportCurrentCsv">
      <Download />
      Export report CSV
    </button>
  </div>

  <div class="tabs">
    <button
      type="button"
      class="tab-btn"
      :class="{ active: activeTab === 'sales' }"
      @click="activeTab = 'sales'"
    >
      Sales Summary
    </button>
    <button
      type="button"
      class="tab-btn"
      :class="{ active: activeTab === 'repairs' }"
      @click="activeTab = 'repairs'"
    >
      Repairs Summary
    </button>
    <button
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

  <article v-if="activeTab === 'sales'" class="panel">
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
            <th>SKU</th>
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
</template>
