<script setup>
import { computed, ref, watch } from 'vue'
import { Plus, Trash2, Receipt, X } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { formatCurrency, formatInvoiceStatus } from '@/config/modules'

const auth = useAuthStore()
const canCreateInvoice = computed(() =>
  ['admin', 'manager', 'cashier', 'service_advisor'].includes(auth.user?.role)
)

const props = defineProps({
  orderId: {
    type: Number,
    default: null,
  },
})

const emit = defineEmits(['close', 'updated'])

const loading = ref(false)
const saving = ref(false)
const creatingInvoice = ref(false)
const error = ref('')
const success = ref('')

const order = ref(null)
const catalogServices = ref([])
const catalogParts = ref([])

const selectedServices = ref([])
const selectedParts = ref([])

const addServiceId = ref('')
const addPartId = ref('')
const invoiceTax = ref(0)

const laborTotal = computed(() =>
  selectedServices.value.reduce((sum, item) => sum + Number(item.price || 0), 0)
)

const partsTotal = computed(() =>
  selectedParts.value.reduce(
    (sum, item) => sum + Number(item.quantity || 0) * Number(item.unit_price || 0),
    0
  )
)

const estimatedSubtotal = computed(() => laborTotal.value + partsTotal.value)

async function loadData() {
  if (!props.orderId) return
  loading.value = true
  error.value = ''
  success.value = ''
  try {
    const [orderRes, servicesRes, partsRes] = await Promise.all([
      api.get(`/repair-orders/${props.orderId}`),
      api.get('/services', { params: { per_page: 100 } }),
      api.get('/parts', { params: { per_page: 100 } }),
    ])

    order.value = orderRes.data
    catalogServices.value = (servicesRes.data.data || []).filter((s) => s.is_active)
    catalogParts.value = partsRes.data.data || []

    selectedServices.value = (orderRes.data.services || []).map((s) => {
      const baseHours = Number(s.labor_hours || 1)
      const basePrice = Number(s.base_price || 0)
      return {
        service_id: s.id,
        name: s.name,
        base_hours: baseHours > 0 ? baseHours : 1,
        base_price: basePrice,
        hours_billed: Number(s.pivot?.hours_billed ?? s.labor_hours),
        price: Number(s.pivot?.price ?? s.base_price),
      }
    })

    selectedParts.value = (orderRes.data.parts || []).map((p) => ({
      part_id: p.id,
      name: p.name,
      sku: p.sku,
      stock_qty: p.stock_qty,
      quantity: Number(p.pivot?.quantity ?? 1),
      unit_price: Number(p.pivot?.unit_price ?? p.unit_price),
    }))
  } catch (err) {
    error.value = formatApiError(err, 'Failed to load repair order details.')
  } finally {
    loading.value = false
  }
}

function addService() {
  if (!addServiceId.value) return
  const svc = catalogServices.value.find((s) => String(s.id) === String(addServiceId.value))
  if (!svc) return
  if (selectedServices.value.some((item) => item.service_id === svc.id)) {
    error.value = 'Service is already attached to this repair order.'
    return
  }

  const baseHours = Number(svc.labor_hours || 1)
  const basePrice = Number(svc.base_price || 0)

  error.value = ''
  selectedServices.value.push({
    service_id: svc.id,
    name: svc.name,
    base_hours: baseHours > 0 ? baseHours : 1,
    base_price: basePrice,
    hours_billed: Number(svc.labor_hours),
    price: basePrice,
  })
  addServiceId.value = ''
}

function updateServicePriceFromHours(item) {
  const hours = Number(item.hours_billed || 0)
  const baseHours = Number(item.base_hours || 1)
  const basePrice = Number(item.base_price || 0)
  if (baseHours > 0 && basePrice > 0) {
    item.price = Number(((hours / baseHours) * basePrice).toFixed(2))
  }
}

function addPart() {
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
      unit_price: Number(part.unit_price),
    })
  }
  error.value = ''
  addPartId.value = ''
}

function removeService(idx) {
  selectedServices.value.splice(idx, 1)
}

function removePart(idx) {
  selectedParts.value.splice(idx, 1)
}

async function saveLineItems() {
  if (!order.value) return
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const { data } = await api.put(`/repair-orders/${order.value.id}`, {
      services: selectedServices.value.map((s) => ({
        service_id: s.service_id,
        hours_billed: Number(s.hours_billed),
        price: Number(s.price),
      })),
      parts: selectedParts.value.map((p) => ({
        part_id: p.part_id,
        quantity: Number(p.quantity),
        unit_price: Number(p.unit_price),
      })),
    })

    order.value = data.data
    success.value = 'Services, parts, and stock updated.'
    emit('updated')
  } catch (err) {
    error.value = formatApiError(err, 'Failed to save repair order line items.')
  } finally {
    saving.value = false
  }
}

async function createInvoice() {
  if (!order.value) return
  creatingInvoice.value = true
  error.value = ''
  success.value = ''
  try {
    await saveLineItems()
    if (error.value) return

    const { data } = await api.post('/invoices', {
      repair_order_id: order.value.id,
      issued_at: new Date().toISOString().slice(0, 10),
      subtotal: estimatedSubtotal.value,
      tax: Number(invoiceTax.value || 0),
      status: 'Unpaid',
    })

    order.value.invoice = data.data
    success.value = `Invoice INV-${String(data.data.id).padStart(4, '0')} created.`
    emit('updated')
  } catch (err) {
    error.value = formatApiError(err, 'Unable to create invoice.')
  } finally {
    creatingInvoice.value = false
  }
}

watch(
  () => props.orderId,
  (val) => {
    if (val) loadData()
  },
  { immediate: true }
)
</script>

<template>
  <div v-if="orderId" class="modal-backdrop" @click.self="emit('close')">
    <div class="modal-card modal-wide">
      <div class="modal-head">
        <div>
          <h3>Services, Parts &amp; Billing</h3>
          <small v-if="order" class="text-slate-500">
            RO-{{ String(order.id).padStart(4, '0') }} · {{ order.customer?.full_name }} ·
            {{ order.vehicle?.plate_no }} ({{ order.status }})
          </small>
        </div>
        <button type="button" class="icon-btn" @click="emit('close')">
          <X class="w-4 h-4" />
        </button>
      </div>

      <div class="modal-body">
        <div v-if="error" class="alert-banner">{{ error }}</div>
        <div v-if="success" class="success-banner">{{ success }}</div>

        <div v-if="loading" class="empty">Loading repair order details...</div>

        <template v-else-if="order">
          <!-- Services -->
          <div class="subpanel">
            <div class="subpanel-head">
              <b>Services (Labor)</b>
              <div class="tools">
                <select v-model="addServiceId" class="outline" @change="addService">
                  <option value="">Select service...</option>
                  <option v-for="s in catalogServices" :key="s.id" :value="s.id">
                    {{ s.name }} ({{ formatCurrency(s.base_price) }})
                  </option>
                </select>
                <button type="button" class="outline" @click="addService">
                  <Plus /> Add
                </button>
              </div>
            </div>

            <div class="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>SERVICE</th>
                    <th>HOURS</th>
                    <th>PRICE</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, idx) in selectedServices" :key="item.service_id">
                    <td><b>{{ item.name }}</b></td>
                    <td>
                      <input
                        v-model.number="item.hours_billed"
                        type="number"
                        step="0.25"
                        min="0"
                        class="mini-input"
                        @input="updateServicePriceFromHours(item)"
                      />
                    </td>
                    <td>
                      <input
                        v-model.number="item.price"
                        type="number"
                        step="0.01"
                        min="0"
                        class="mini-input"
                      />
                    </td>
                    <td>
                      <button type="button" class="icon-btn danger" @click="removeService(idx)">
                        <Trash2 class="w-3.5 h-3.5" />
                      </button>
                    </td>
                  </tr>
                  <tr v-if="!selectedServices.length">
                    <td colspan="4" class="empty">No services attached yet.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Parts -->
          <div class="subpanel">
            <div class="subpanel-head">
              <b>Spare Parts Used</b>
              <div class="tools">
                <select v-model="addPartId" class="outline" @change="addPart">
                  <option value="">Select part...</option>
                  <option v-for="p in catalogParts" :key="p.id" :value="p.id">
                    {{ p.name }} ({{ p.sku }} · Stock: {{ p.stock_qty }})
                  </option>
                </select>
                <button type="button" class="outline" @click="addPart">
                  <Plus /> Add
                </button>
              </div>
            </div>

            <div class="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>PART</th>
                    <th>QTY</th>
                    <th>UNIT PRICE</th>
                    <th>LINE TOTAL</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, idx) in selectedParts" :key="item.part_id">
                    <td>
                      <b>{{ item.name }}</b>
                      <small>{{ item.sku }}</small>
                    </td>
                    <td>
                      <input
                        v-model.number="item.quantity"
                        type="number"
                        min="1"
                        class="mini-input"
                      />
                    </td>
                    <td>
                      <input
                        v-model.number="item.unit_price"
                        type="number"
                        step="0.01"
                        min="0"
                        class="mini-input"
                      />
                    </td>
                    <td><b>{{ formatCurrency(item.quantity * item.unit_price) }}</b></td>
                    <td>
                      <button type="button" class="icon-btn danger" @click="removePart(idx)">
                        <Trash2 class="w-3.5 h-3.5" />
                      </button>
                    </td>
                  </tr>
                  <tr v-if="!selectedParts.length">
                    <td colspan="5" class="empty">No spare parts attached yet.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Totals & 1-click invoice -->
          <div class="summary-bar">
            <div>
              <small>Labor: {{ formatCurrency(laborTotal) }} · Parts: {{ formatCurrency(partsTotal) }}</small>
              <div>
                <strong>Subtotal: {{ formatCurrency(estimatedSubtotal) }}</strong>
                <span v-if="!order.invoice" class="ml-2 text-xs text-slate-600">
                  · Total: <strong>{{ formatCurrency(estimatedSubtotal + Number(invoiceTax || 0)) }}</strong>
                </span>
              </div>
            </div>

            <div v-if="order.invoice" class="badge good">
              Invoiced: INV-{{ String(order.invoice.id).padStart(4, '0') }} ({{ formatInvoiceStatus(order.invoice.status) }})
            </div>
            <div v-else-if="canCreateInvoice" class="tools">
              <label class="text-xs flex items-center gap-1">
                Tax:
                <input v-model.number="invoiceTax" type="number" step="0.01" min="0" class="mini-input" />
              </label>
              <button
                type="button"
                class="outline"
                @click="invoiceTax = Number((estimatedSubtotal * 0.12).toFixed(2))"
              >
                12% VAT
              </button>
              <button
                type="button"
                class="outline"
                :disabled="creatingInvoice || saving"
                @click="createInvoice"
              >
                <Receipt />
                {{ creatingInvoice ? 'Creating...' : 'Create Invoice' }}
              </button>
            </div>
          </div>
        </template>
      </div>

      <div class="modal-foot">
        <button type="button" class="outline" @click="emit('close')">Close</button>
        <button
          type="button"
          class="primary"
          :disabled="saving || loading"
          @click="saveLineItems"
        >
          {{ saving ? 'Saving...' : 'Save Changes' }}
        </button>
      </div>
    </div>
  </div>
</template>
