<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  Wrench,
  ClipboardCheck,
  Package,
  History,
  Play,
  ShieldCheck,
  CheckCircle2,
  Plus,
  Trash2,
  Save,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { REPAIR_STATUSES } from '@/config/modules'

const route = useRoute()
const router = useRouter()

const activeTab = ref('orders')
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const notice = ref('')

const allOrders = ref([])
const catalogParts = ref([])
const selectedOrderId = ref(null)

// Inspection & repair notes form
const inspectionForm = reactive({
  status: 'Diagnosing',
  diagnosis: '',
  vehicle_condition: '',
  recommended_services: '',
  notes: '',
})

// Parts request state
const selectedParts = ref([])
const addPartId = ref('')

const activeOrders = computed(() =>
  allOrders.value.filter((o) => !['Completed', 'Cancelled'].includes(o.status))
)

const historyOrders = computed(() =>
  allOrders.value.filter((o) => ['Completed', 'Ready for Pickup'].includes(o.status))
)

const selectedOrder = computed(() =>
  allOrders.value.find((o) => Number(o.id) === Number(selectedOrderId.value)) || null
)

const mechanicAllowedStatuses = REPAIR_STATUSES.filter((s) =>
  ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check', 'Ready for Pickup', 'Completed'].includes(s)
)

function statusClass(status) {
  if (['Completed', 'Confirmed'].includes(status)) return 'good'
  if (['Waiting Approval', 'Pending'].includes(status)) return 'warn'
  if (['Quality Check', 'Ready for Pickup', 'In Progress', 'Diagnosing'].includes(status)) return 'blue'
  return 'muted'
}

function selectOrder(order) {
  if (!order) return
  selectedOrderId.value = order.id
  inspectionForm.status = mechanicAllowedStatuses.includes(order.status) ? order.status : 'Diagnosing'
  inspectionForm.diagnosis = order.diagnosis || ''
  inspectionForm.vehicle_condition = order.vehicle_condition || ''
  inspectionForm.recommended_services = order.recommended_services || ''
  inspectionForm.notes = order.notes || ''
  selectedParts.value = (order.parts || []).map((p) => ({
    part_id: p.id,
    name: p.name,
    sku: p.sku,
    stock_qty: p.stock_qty,
    quantity: Number(p.pivot?.quantity ?? 1),
  }))
}

async function loadWorkbench() {
  loading.value = true
  error.value = ''
  try {
    const [ordersRes, partsRes] = await Promise.all([
      api.get('/repair-orders', { params: { per_page: 50 } }),
      api.get('/parts', { params: { per_page: 100 } }),
    ])
    allOrders.value = ordersRes.data.data || []
    catalogParts.value = partsRes.data.data || []

    const queryOrderId = Number(route.query.order || 0)
    const target =
      allOrders.value.find((o) => o.id === queryOrderId) ||
      allOrders.value.find((o) => o.id === selectedOrderId.value) ||
      activeOrders.value[0] ||
      allOrders.value[0] ||
      null
    if (target) selectOrder(target)
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load assigned repair orders.')
  } finally {
    loading.value = false
  }
}

async function updateStatus(order, nextStatus) {
  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    await api.patch(`/repair-orders/${order.id}/status`, { status: nextStatus })
    notice.value = `RO-${String(order.id).padStart(4, '0')} marked as ${nextStatus}.`
    await loadWorkbench()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to update repair status.')
  } finally {
    saving.value = false
  }
}

async function saveInspection() {
  if (!selectedOrder.value) return
  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    await api.put(`/repair-orders/${selectedOrder.value.id}`, {
      status: inspectionForm.status,
      diagnosis: inspectionForm.diagnosis.trim() || null,
      vehicle_condition: inspectionForm.vehicle_condition.trim() || null,
      recommended_services: inspectionForm.recommended_services.trim() || null,
      notes: inspectionForm.notes.trim() || null,
    })
    notice.value = `Inspection results and repair notes saved for RO-${String(selectedOrder.value.id).padStart(4, '0')}.`
    await loadWorkbench()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to save inspection notes.')
  } finally {
    saving.value = false
  }
}

function addPartToOrder() {
  if (!addPartId.value) return
  const part = catalogParts.value.find((p) => String(p.id) === String(addPartId.value))
  if (!part) return
  const existing = selectedParts.value.find((item) => item.part_id === part.id)
  if (existing) {
    existing.quantity += 1
  } else {
    selectedParts.value.push({
      part_id: part.id,
      name: part.name,
      sku: part.sku,
      stock_qty: part.stock_qty,
      quantity: 1,
    })
  }
  addPartId.value = ''
}

function removePartAt(idx) {
  selectedParts.value.splice(idx, 1)
}

async function saveRequestedParts() {
  if (!selectedOrder.value) return
  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    await api.put(`/repair-orders/${selectedOrder.value.id}`, {
      parts: selectedParts.value.map((p) => ({
        part_id: p.part_id,
        quantity: Number(p.quantity),
      })),
    })
    notice.value = `Spare parts updated for RO-${String(selectedOrder.value.id).padStart(4, '0')}.`
    await loadWorkbench()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to request or update spare parts.')
  } finally {
    saving.value = false
  }
}

function switchTab(tab, order = null) {
  activeTab.value = tab
  if (order) selectOrder(order)
  router.replace({ query: { tab, ...(selectedOrderId.value ? { order: selectedOrderId.value } : {}) } })
}

watch(
  () => route.query.tab,
  (val) => {
    if (['orders', 'inspection', 'parts', 'history'].includes(val)) {
      activeTab.value = val
    }
  },
  { immediate: true }
)

onMounted(loadWorkbench)
</script>

<template>
  <div class="module-intro">
    <div>
      <small>PITSTOP AUTO HUB · MECHANIC WORKBENCH</small>
      <h2>My Assigned Repairs &amp; Inspections</h2>
      <p>Inspect vehicles, update repair progress, request spare parts, and review your completed work history.</p>
    </div>
  </div>

  <div class="tabs">
    <button type="button" class="tab-btn" :class="{ active: activeTab === 'orders' }" @click="switchTab('orders')">
      My Repair Orders ({{ activeOrders.length }})
    </button>
    <button type="button" class="tab-btn" :class="{ active: activeTab === 'inspection' }" @click="switchTab('inspection')">
      Vehicle Inspection
    </button>
    <button type="button" class="tab-btn" :class="{ active: activeTab === 'parts' }" @click="switchTab('parts')">
      Request Spare Parts
    </button>
    <button type="button" class="tab-btn" :class="{ active: activeTab === 'history' }" @click="switchTab('history')">
      Repair History ({{ historyOrders.length }})
    </button>
  </div>

  <div v-if="error" class="alert-banner">{{ error }}</div>
  <div v-if="notice" class="success-banner mb-4">{{ notice }}</div>

  <!-- TAB 1: My Active Repair Orders -->
  <article v-if="activeTab === 'orders'" class="panel">
    <div class="panel-head">
      <div>
        <small>ASSIGNED TO YOU</small>
        <h3>Active Repair Orders</h3>
      </div>
      <span class="text-xs text-slate-500">{{ activeOrders.length }} active jobs</span>
    </div>

    <div v-if="loading" class="empty">Loading assigned repairs...</div>
    <div v-else-if="!activeOrders.length" class="empty">No active repair orders are assigned to you right now.</div>
    <div v-else class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>ORDER / PRIORITY</th>
            <th>VEHICLE DETAILS</th>
            <th>REQUESTED SERVICES &amp; PROBLEM</th>
            <th>STATUS</th>
            <th>ACTIONS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="order in activeOrders" :key="order.id">
            <td>
              <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
              <small>Priority: {{ order.priority || 'Normal' }}</small>
            </td>
            <td>
              <b>{{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model} ${order.vehicle.year || ''}` : '—' }}</b>
              <small>
                {{ order.vehicle?.plate_no }}
                <template v-if="order.vehicle?.mileage"> · {{ order.vehicle.mileage }} km</template>
                · {{ order.customer?.full_name }}
              </small>
            </td>
            <td>
              <b>{{ (order.services || []).map((s) => s.name).join(', ') || 'General Inspection' }}</b>
              <small>{{ order.notes || order.diagnosis || 'No notes recorded yet' }}</small>
            </td>
            <td><span class="badge" :class="statusClass(order.status)">{{ order.status }}</span></td>
            <td>
              <div class="row-actions">
                <button
                  v-if="['Pending', 'Confirmed', 'Diagnosing'].includes(order.status)"
                  type="button"
                  class="icon-btn"
                  style="border-color: #2563eb; color: #1d4ed8; background: #eff6ff;"
                  :disabled="saving"
                  @click="updateStatus(order, 'In Progress')"
                >
                  <Play class="w-3.5 h-3.5" /> Start Repair
                </button>
                <button type="button" class="icon-btn" @click="switchTab('inspection', order)">
                  <ClipboardCheck class="w-3.5 h-3.5" /> Inspect
                </button>
                <button type="button" class="icon-btn" @click="switchTab('parts', order)">
                  <Package class="w-3.5 h-3.5" /> Parts
                </button>
                <button
                  v-if="order.status === 'In Progress'"
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  :disabled="saving"
                  @click="updateStatus(order, 'Quality Check')"
                >
                  <ShieldCheck class="w-3.5 h-3.5" /> Quality Check
                </button>
                <button
                  v-if="order.status === 'Quality Check'"
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  :disabled="saving"
                  @click="updateStatus(order, 'Ready for Pickup')"
                >
                  <CheckCircle2 class="w-3.5 h-3.5" /> Ready for Pickup
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>

  <!-- TAB 2: Vehicle Inspection & Repair Progress -->
  <div v-else-if="activeTab === 'inspection'" class="grid grid-cols-1 lg:grid-cols-[0.9fr_1.4fr] gap-4">
    <article class="panel p-4 space-y-2">
      <h3 class="m-0 text-sm font-bold">Select Assigned Vehicle</h3>
      <div v-if="!activeOrders.length" class="empty">No active vehicles assigned.</div>
      <button
        v-for="order in activeOrders"
        :key="order.id"
        type="button"
        class="w-full text-left rounded-xl border p-3 transition"
        :class="Number(selectedOrderId) === order.id ? 'border-[#ef633b] bg-rose-50/50' : 'border-slate-200 bg-white hover:border-slate-300'"
        @click="selectOrder(order)"
      >
        <div class="flex items-center justify-between gap-2">
          <strong class="text-xs text-slate-900">RO-{{ String(order.id).padStart(4, '0') }}</strong>
          <span class="badge" :class="statusClass(order.status)">{{ order.status }}</span>
        </div>
        <div class="text-xs font-semibold text-slate-700 mt-1">
          {{ order.vehicle?.make }} {{ order.vehicle?.model }} ({{ order.vehicle?.plate_no }})
        </div>
        <small class="text-slate-500">{{ (order.services || []).map((s) => s.name).join(', ') || 'Inspection' }}</small>
      </button>
    </article>

    <form v-if="selectedOrder" class="panel p-5 space-y-3" @submit.prevent="saveInspection">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
        <div>
          <small class="text-[10px] font-bold uppercase tracking-wider text-[#ef633b]">VEHICLE INSPECTION SHEET</small>
          <h3 class="m-0 text-base font-extrabold">
            RO-{{ String(selectedOrder.id).padStart(4, '0') }} · {{ selectedOrder.vehicle?.make }} {{ selectedOrder.vehicle?.model }} ({{ selectedOrder.vehicle?.plate_no }})
          </h3>
          <small class="text-slate-500">
            Customer: {{ selectedOrder.customer?.full_name }}
            <template v-if="selectedOrder.vehicle?.vin"> · VIN: {{ selectedOrder.vehicle.vin }}</template>
            <template v-if="selectedOrder.vehicle?.mileage"> · Mileage: {{ selectedOrder.vehicle.mileage }} km</template>
          </small>
        </div>
      </div>

      <div class="field">
        <label for="mech-status">Repair Progress Stage</label>
        <select id="mech-status" v-model="inspectionForm.status">
          <option v-for="s in mechanicAllowedStatuses" :key="s" :value="s">{{ s }}</option>
        </select>
      </div>

      <div class="field">
        <label for="mech-condition">Vehicle Condition Notes (Exterior / Fluid / Wear Check)</label>
        <textarea
          id="mech-condition"
          v-model="inspectionForm.vehicle_condition"
          placeholder="Document initial vehicle condition, fluid levels, tire wear, warning lights..."
        />
      </div>

      <div class="field">
        <label for="mech-diagnosis">Initial Inspection Results &amp; Diagnosis</label>
        <textarea
          id="mech-diagnosis"
          v-model="inspectionForm.diagnosis"
          placeholder="Record diagnostic findings and root cause..."
        />
      </div>

      <div class="field">
        <label for="mech-recommended">Additional Problems Found &amp; Recommended Services</label>
        <textarea
          id="mech-recommended"
          v-model="inspectionForm.recommended_services"
          placeholder="List any additional issues discovered and recommended repair services (set stage to Waiting Approval to alert staff)..."
        />
      </div>

      <div class="field">
        <label for="mech-notes">Repair Notes &amp; Completed Tasks</label>
        <textarea
          id="mech-notes"
          v-model="inspectionForm.notes"
          placeholder="Log work performed, torque specs, road-test results, or handoff notes..."
        />
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
        <button
          type="button"
          class="outline"
          :disabled="saving"
          @click="inspectionForm.status = 'Quality Check'; saveInspection()"
        >
          <ShieldCheck class="w-4 h-4" /> Save &amp; Submit for Quality Check
        </button>
        <button type="submit" class="primary" :disabled="saving">
          <Save class="w-4 h-4" /> {{ saving ? 'Saving...' : 'Save Inspection & Notes' }}
        </button>
      </div>
    </form>
  </div>

  <!-- TAB 3: Request Spare Parts -->
  <article v-else-if="activeTab === 'parts'" class="panel p-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
      <div>
        <h3 class="m-0 text-sm font-extrabold">Request &amp; Attach Spare Parts</h3>
        <small class="text-slate-500">Select an assigned repair order and attach needed spare parts from workshop stock.</small>
      </div>
      <select
        v-model="selectedOrderId"
        class="outline"
        @change="selectOrder(activeOrders.find((o) => Number(o.id) === Number(selectedOrderId)))"
      >
        <option v-for="order in activeOrders" :key="order.id" :value="order.id">
          RO-{{ String(order.id).padStart(4, '0') }} · {{ order.vehicle?.plate_no }} ({{ order.status }})
        </option>
      </select>
    </div>

    <div v-if="!selectedOrder" class="empty">No active assigned repair order selected.</div>
    <template v-else>
      <div class="flex flex-wrap items-center gap-2">
        <select v-model="addPartId" class="outline flex-1" @change="addPartToOrder">
          <option value="">Select spare part to request...</option>
          <option v-for="p in catalogParts" :key="p.id" :value="p.id" :disabled="p.stock_qty <= 0">
            {{ p.name }} ({{ p.sku }}) — In Stock: {{ p.stock_qty }}
          </option>
        </select>
        <button type="button" class="outline" @click="addPartToOrder">
          <Plus class="w-4 h-4" /> Add Part
        </button>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>PART</th>
              <th>STOCK AVAILABLE</th>
              <th>QUANTITY USED</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, idx) in selectedParts" :key="item.part_id">
              <td>
                <b>{{ item.name }}</b>
                <small>{{ item.sku }}</small>
              </td>
              <td>{{ item.stock_qty }}</td>
              <td>
                <input v-model.number="item.quantity" type="number" min="1" class="mini-input" />
              </td>
              <td>
                <button type="button" class="icon-btn danger" @click="removePartAt(idx)">
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </td>
            </tr>
            <tr v-if="!selectedParts.length">
              <td colspan="4" class="empty">No spare parts attached to this repair order yet.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex justify-end">
        <button type="button" class="primary" :disabled="saving" @click="saveRequestedParts">
          <Wrench class="w-4 h-4" /> {{ saving ? 'Updating...' : 'Save Spare Parts Used' }}
        </button>
      </div>
    </template>
  </article>

  <!-- TAB 4: Mechanic Repair History -->
  <article v-else class="panel">
    <div class="panel-head">
      <div>
        <small>COMPLETED WORK LOG</small>
        <h3 class="flex items-center gap-1.5">
          <History class="w-4 h-4 text-emerald-600" /> My Repair History
        </h3>
      </div>
      <span class="text-xs text-slate-500">{{ historyOrders.length }} completed jobs</span>
    </div>

    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>ORDER</th>
            <th>VEHICLE</th>
            <th>SERVICES &amp; PARTS</th>
            <th>DIAGNOSIS &amp; NOTES</th>
            <th>STATUS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="order in historyOrders" :key="order.id">
            <td>
              <b>RO-{{ String(order.id).padStart(4, '0') }}</b>
              <small>{{ order.closed_at ? String(order.closed_at).slice(0, 10) : '—' }}</small>
            </td>
            <td>
              <b>{{ order.vehicle ? `${order.vehicle.make} ${order.vehicle.model}` : '—' }}</b>
              <small>{{ order.vehicle?.plate_no }}</small>
            </td>
            <td>
              <b>{{ (order.services || []).map((s) => s.name).join(', ') || 'General Service' }}</b>
              <small v-if="(order.parts || []).length">
                Parts: {{ order.parts.map((p) => `${p.name} x${p.pivot?.quantity ?? 1}`).join(', ') }}
              </small>
            </td>
            <td>
              <b>{{ order.diagnosis || '—' }}</b>
              <small>{{ order.notes || order.vehicle_condition || '' }}</small>
            </td>
            <td><span class="badge" :class="statusClass(order.status)">{{ order.status }}</span></td>
          </tr>
          <tr v-if="!loading && !historyOrders.length">
            <td colspan="5" class="empty">No completed repair orders in your history yet.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>
</template>
