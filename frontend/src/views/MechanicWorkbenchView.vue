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
  Timer,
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
const workSession = ref(null)
const partRequests = ref([])
const requestQuantities = ref({})
const inspectionChecklist = ref([
  { item: 'Brakes', status: 'Not Checked', note: '' },
  { item: 'Tires and wheels', status: 'Not Checked', note: '' },
  { item: 'Lights and signals', status: 'Not Checked', note: '' },
  { item: 'Battery and charging', status: 'Not Checked', note: '' },
  { item: 'Fluids and leaks', status: 'Not Checked', note: '' },
])
const repairPhotos = ref([])
const photoFile = ref(null)
const photoCaption = ref('')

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
  if (Array.isArray(order.inspection_checklist) && order.inspection_checklist.length) inspectionChecklist.value = order.inspection_checklist.map((item) => ({ ...item }))
  api.get(`/repair-orders/${order.id}/photos`).then(({ data }) => { repairPhotos.value = data.data || [] }).catch(() => { repairPhotos.value = [] })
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
    const requestsRes = await api.get('/parts-requests', { params: { per_page: 50 } })
    partRequests.value = requestsRes.data.data || []

    const queryOrderId = Number(route.query.order || 0)
    const target =
      allOrders.value.find((o) => o.id === queryOrderId) ||
      allOrders.value.find((o) => o.id === selectedOrderId.value) ||
      activeOrders.value[0] ||
      allOrders.value[0] ||
      null
    if (target) {
      selectOrder(target)
      const sessions = await api.get(`/repair-orders/${target.id}/work/sessions`)
      workSession.value = (sessions.data.data || []).find((session) => !session.ended_at) || null
    }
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
      inspection_checklist: inspectionChecklist.value,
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

async function uploadRepairPhoto() {
  if (!selectedOrder.value || !photoFile.value) return
  const body = new FormData()
  body.append('photo', photoFile.value)
  body.append('caption', photoCaption.value.trim())
  saving.value = true
  try {
    await api.post(`/repair-orders/${selectedOrder.value.id}/photos`, body, { headers: { 'Content-Type': 'multipart/form-data' } })
    photoFile.value = null
    photoCaption.value = ''
    const { data } = await api.get(`/repair-orders/${selectedOrder.value.id}/photos`)
    repairPhotos.value = data.data || []
    notice.value = 'Repair photo uploaded.'
  } catch (err) {
    error.value = formatApiError(err, 'Unable to upload repair photo.')
  } finally {
    saving.value = false
  }
}

function removePartAt(idx) {
  selectedParts.value.splice(idx, 1)
}

async function saveRequestedParts() {
  if (!selectedOrder.value) return
  const pending = selectedParts.value.filter((p) => Number(requestQuantities.value[p.part_id] || 0) > 0)
  if (!pending.length) {
    error.value = 'Enter a quantity for at least one part.'
    return
  }
  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    for (const item of pending) {
      await api.post('/parts-requests', {
        repair_order_id: selectedOrder.value.id,
        part_id: item.part_id,
        quantity: Number(requestQuantities.value[item.part_id]),
      })
    }
    requestQuantities.value = {}
    notice.value = `Parts request submitted for RO-${String(selectedOrder.value.id).padStart(4, '0')}.`
    await loadWorkbench()
  } catch (err) {
    error.value = formatApiError(err, 'Unable to request or update spare parts.')
  } finally {
    saving.value = false
  }
}

async function toggleWorkTimer(order) {
  saving.value = true
  error.value = ''
  try {
    if (workSession.value?.repair_order_id === order.id) {
      await api.post(`/repair-orders/${order.id}/work/stop`)
      workSession.value = null
      notice.value = 'Work timer stopped.'
    } else {
      const { data } = await api.post(`/repair-orders/${order.id}/work/start`)
      workSession.value = data.data
      notice.value = 'Work timer started.'
    }
  } catch (err) {
    error.value = formatApiError(err, 'Unable to update work timer.')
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
    <p class="module-description">Inspect vehicles, update repair progress, request spare parts, and review your completed work history.</p>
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
                <button
                  type="button"
                  class="icon-btn"
                  :disabled="saving"
                  @click="toggleWorkTimer(order)"
                >
                  <Timer class="w-3.5 h-3.5" />
                  {{ workSession?.repair_order_id === order.id ? 'Stop Timer' : 'Start Timer' }}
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

      <div class="rounded-xl border border-slate-200 p-3 space-y-2">
        <h4 class="m-0 text-xs font-extrabold">Inspection checklist</h4>
        <div v-for="item in inspectionChecklist" :key="item.item" class="grid grid-cols-1 sm:grid-cols-[1fr_130px_1.2fr] gap-2 items-center">
          <span class="text-xs font-semibold">{{ item.item }}</span>
          <select v-model="item.status" class="outline"><option>Not Checked</option><option>Pass</option><option>Attention</option><option>Fail</option></select>
          <input v-model="item.note" class="outline" :aria-label="`${item.item} note`" placeholder="Optional note" />
        </div>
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
      <div class="border-t border-slate-100 pt-3 space-y-2">
        <h4 class="m-0 text-xs font-extrabold">Repair photos</h4>
        <div class="flex flex-wrap gap-2 items-center">
          <input type="file" accept="image/*" @change="photoFile = $event.target.files?.[0] || null" />
          <input v-model="photoCaption" type="text" maxlength="255" placeholder="Short note for the customer (optional)" aria-label="Photo note for customer" />
          <button type="button" class="outline" :disabled="!photoFile || saving" @click="uploadRepairPhoto">Upload photo</button>
        </div>
        <div class="flex flex-wrap gap-2">
          <a v-for="photo in repairPhotos" :key="photo.id" :href="photo.url" target="_blank" class="text-xs text-blue-700 underline">{{ photo.caption || 'View inspection photo' }}</a>
          <span v-if="!repairPhotos.length" class="text-xs text-slate-500">No photos uploaded.</span>
        </div>
      </div>
    </form>
  </div>

  <!-- TAB 3: Request Spare Parts -->
  <article v-else-if="activeTab === 'parts'" class="panel p-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
      <div>
        <h3 class="m-0 text-sm font-extrabold">Request Spare Parts</h3>
        <small class="text-slate-500">Requests go to the staff or manager for review before parts are issued.</small>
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
      <p class="text-xs text-slate-500">Available stock is shown below. Stock is deducted after staff approves your request.</p>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>PART</th>
              <th>STOCK AVAILABLE</th>
              <th>QUANTITY TO REQUEST</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in catalogParts" :key="item.id">
              <td>
                <b>{{ item.name }}</b>
                <small>{{ item.sku }}</small>
              </td>
              <td>{{ item.stock_qty }}</td>
              <td>
                <input v-model.number="requestQuantities[item.id]" type="number" min="0" :max="item.stock_qty" class="mini-input" />
              </td>
            </tr>
            <tr v-if="!catalogParts.length">
              <td colspan="3" class="empty">No parts are available.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex justify-end">
        <button type="button" class="primary" :disabled="saving" @click="saveRequestedParts">
          <Package class="w-4 h-4" /> {{ saving ? 'Submitting...' : 'Submit Parts Request' }}
        </button>
      </div>
      <div class="border-t border-slate-100 pt-3">
        <h4 class="text-xs font-extrabold">My requests</h4>
        <p v-for="request in partRequests.filter((r) => r.repair_order_id === selectedOrder.id)" :key="request.id" class="text-xs text-slate-600">
          {{ request.part?.name }} × {{ request.quantity }} · {{ request.status }}
        </p>
        <p v-if="!partRequests.some((r) => r.repair_order_id === selectedOrder.id)" class="text-xs text-slate-500">No requests yet.</p>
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
