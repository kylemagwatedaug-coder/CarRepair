<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import {
  Search,
  Plus,
  Download,
  Pencil,
  Trash2,
  SlidersHorizontal,
  ClipboardList,
  Printer,
  RotateCcw,
  CheckCircle2,
  MoreVertical,
  Send,
  X,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { moduleDefinitions, REPAIR_STATUSES } from '@/config/modules'
import RepairOrderItemsModal from '@/components/RepairOrderItemsModal.vue'
import InvoiceReceiptModal from '@/components/InvoiceReceiptModal.vue'

const route = useRoute()
const auth = useAuthStore()

const moduleDef = computed(() => moduleDefinitions[route.meta.key] || moduleDefinitions.employees)
const visibleTabs = computed(() =>
  moduleDef.value.tabs.filter(
    (tab) => !tab.allowedRoles || tab.allowedRoles.includes(auth.user?.role)
  )
)

const activeTabIndex = ref(0)
const activeTab = computed(() => visibleTabs.value[activeTabIndex.value] || visibleTabs.value[0])

const rows = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const searchQuery = ref('')
const loading = ref(false)
const error = ref('')

// Create / Edit modal state
const modalOpen = ref(false)
const editingId = ref(null)
const saving = ref(false)
const formError = ref('')
const fieldErrors = ref({})
const formState = reactive({})
const relationOptions = reactive({})

// Specialized modals
const statusModalRow = ref(null)
const statusValue = ref('Pending')

const confirmModalRow = ref(null)
const confirmMechanicId = ref('')
const confirmEmailMessage = ref('')
const confirmNotice = ref(null)

const stockModalRow = ref(null)
const stockChange = ref(1)
const stockReason = ref('')

const lineItemsOrderId = ref(null)
const receiptInvoiceId = ref(null)

const reverseModalRow = ref(null)
const reverseReason = ref('')

// Row 3-dots action menu
const openMenuRow = ref(null)
const menuPosition = ref({ top: 0, left: 0, openUp: false })
const hasMoreMenu = computed(() =>
  Boolean(activeTab.value?.supportsStatusUpdate || !activeTab.value?.immutableRecords)
)

function closeRowMenu() {
  openMenuRow.value = null
}

function toggleRowMenu(row, event) {
  if (openMenuRow.value?.id === row.id) {
    closeRowMenu()
    return
  }

  const rect = event.currentTarget.getBoundingClientRect()
  const menuWidth = 160
  const estimatedHeight = 128
  const openUp = rect.bottom + estimatedHeight > window.innerHeight && rect.top > estimatedHeight

  menuPosition.value = {
    top: openUp ? rect.top - 6 : rect.bottom + 6,
    left: Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8)),
    openUp,
  }
  openMenuRow.value = row
}

function handleGlobalKeydown(event) {
  if (event.key === 'Escape') {
    closeRowMenu()
  }
}

function handleMenuAction(action) {
  const row = openMenuRow.value
  closeRowMenu()
  if (!row) return

  if (action === 'status') openStatusModal(row)
  else if (action === 'edit') openEditModal(row)
  else if (action === 'delete') deleteRecord(row)
}

onMounted(() => {
  window.addEventListener('click', closeRowMenu)
  window.addEventListener('resize', closeRowMenu)
  window.addEventListener('scroll', closeRowMenu, true)
  window.addEventListener('keydown', handleGlobalKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('click', closeRowMenu)
  window.removeEventListener('resize', closeRowMenu)
  window.removeEventListener('scroll', closeRowMenu, true)
  window.removeEventListener('keydown', handleGlobalKeydown)
})

function getNestedValue(obj, path) {
  return path.split('.').reduce((acc, part) => (acc == null ? undefined : acc[part]), obj)
}

function cellText(row, col) {
  if (col.render) return col.render(row)
  const raw = getNestedValue(row, col.key)
  if (col.format) return col.format(raw)
  return raw ?? '—'
}

function cellSubText(row, col) {
  if (col.subRender) return col.subRender(row)
  if (col.subKey) return getNestedValue(row, col.subKey) || ''
  return ''
}

function badgeClass(value) {
  if (['Active', 'Paid', 'Completed', 'Confirmed', 'Posted', 'admin'].includes(value)) return 'good'
  if (['Pending', 'Waiting Approval', 'Partially Paid', 'manager', 'service_advisor'].includes(value))
    return 'warn'
  if (['Quality Check', 'Ready for Pickup', 'cashier', 'mechanic'].includes(value)) return 'blue'
  if (['Inactive', 'Cancelled', 'Void', 'Reversed'].includes(value)) return 'muted'
  return ''
}

function canConfirmRow(row) {
  if (!activeTab.value?.supportsConfirmEmail) return false
  if (activeTab.value.canConfirmRoles && !activeTab.value.canConfirmRoles.includes(auth.user?.role)) {
    return false
  }
  return row.status === 'Pending' || (row.status === 'Confirmed' && row.email_status === 'failed')
}

function buildDefaultEmailNote(row) {
  const servicesText = Array.isArray(row.services) && row.services.length
    ? row.services.map((s) => s.name).join(', ')
    : 'your requested service'
  return `Please arrive 10 minutes before your schedule for ${servicesText}. Thank you!`
}

function isFieldRequired(field) {
  if (field.requiredOnCreate) return !editingId.value
  return Boolean(field.required)
}

async function fetchRecords(page = 1) {
  if (!activeTab.value) return
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get(activeTab.value.endpoint, {
      params: {
        page,
        per_page: 15,
        search: searchQuery.value.trim() || undefined,
      },
    })
    rows.value = data.data || []
    pagination.value = {
      current_page: data.current_page || 1,
      last_page: data.last_page || 1,
      total: data.total || 0,
    }
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load records.')
  } finally {
    loading.value = false
  }
}

async function loadSelectOptions() {
  const endpoints = [
    ...new Set(activeTab.value.fields.map((f) => f.optionEndpoint).filter(Boolean)),
  ]
  await Promise.all(
    endpoints.map(async (ep) => {
      try {
        const { data } = await api.get(ep, { params: { per_page: 100 } })
        relationOptions[ep] = data.data || []
      } catch {
        relationOptions[ep] = []
      }
    })
  )
}

function filteredOptions(field) {
  const list = relationOptions[field.optionEndpoint] || []
  if (!field.dependsOn) return list
  const parentVal = formState[field.dependsOn]
  if (!parentVal) return list
  return list.filter((item) => String(item[field.dependsOn]) === String(parentVal))
}

async function openCreateModal() {
  editingId.value = null
  formError.value = ''
  fieldErrors.value = {}

  Object.keys(formState).forEach((k) => delete formState[k])
  for (const field of activeTab.value.fields) {
    formState[field.name] = field.default ?? ''
  }

  await loadSelectOptions()
  modalOpen.value = true
}

async function openEditModal(row) {
  editingId.value = row.id
  formError.value = ''
  fieldErrors.value = {}

  Object.keys(formState).forEach((k) => delete formState[k])
  for (const field of activeTab.value.fields) {
    if (field.createOnly) continue
    if (field.type === 'password') {
      formState[field.name] = ''
      continue
    }
    let val = row[field.name]
    if (field.name === 'employee_id' && row.employee?.id) {
      val = row.employee.id
    }
    if (field.type === 'date' && val) {
      val = String(val).slice(0, 10)
    }
    formState[field.name] = val ?? (field.default ?? '')
  }

  await loadSelectOptions()
  modalOpen.value = true
}

function buildPayload() {
  const payload = {}
  for (const field of activeTab.value.fields) {
    if (editingId.value && field.createOnly) continue
    const val = formState[field.name]
    if (field.type === 'password' && editingId.value && !val) continue
    if (field.type === 'checkbox') {
      payload[field.name] = Boolean(val)
    } else if (val === '' || val === null || val === undefined) {
      if (!isFieldRequired(field)) payload[field.name] = null
    } else {
      payload[field.name] = val
    }
  }
  return payload
}

async function saveRecord() {
  saving.value = true
  formError.value = ''
  fieldErrors.value = {}
  try {
    const payload = buildPayload()
    if (editingId.value) {
      await api.put(`${activeTab.value.endpoint}/${editingId.value}`, payload)
    } else {
      await api.post(activeTab.value.endpoint, payload)
    }
    modalOpen.value = false
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to save record.')
    fieldErrors.value = err?.response?.data?.errors || {}
  } finally {
    saving.value = false
  }
}

async function deleteRecord(row) {
  if (!window.confirm('Are you sure you want to delete this record?')) return
  error.value = ''
  try {
    await api.delete(`${activeTab.value.endpoint}/${row.id}`)
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    error.value = formatApiError(err, 'Unable to delete record.')
  }
}

function openStatusModal(row) {
  statusModalRow.value = row
  statusValue.value = row.status
  formError.value = ''
}

async function saveStatus() {
  if (!statusModalRow.value) return
  saving.value = true
  formError.value = ''
  try {
    await api.patch(`/repair-orders/${statusModalRow.value.id}/status`, {
      status: statusValue.value,
    })
    statusModalRow.value = null
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to update status.')
  } finally {
    saving.value = false
  }
}

async function openConfirmModal(row) {
  confirmModalRow.value = row
  confirmMechanicId.value = row.mechanic_id || ''
  confirmEmailMessage.value = buildDefaultEmailNote(row)
  formError.value = ''
  if (!relationOptions['/employees']?.length) {
    try {
      const { data } = await api.get('/employees', { params: { per_page: 100 } })
      relationOptions['/employees'] = data.data || []
    } catch {
      relationOptions['/employees'] = []
    }
  }
}

async function saveConfirmAndEmail() {
  if (!confirmModalRow.value) return
  saving.value = true
  formError.value = ''
  try {
    const { data } = await api.post(`/repair-orders/${confirmModalRow.value.id}/confirm`, {
      mechanic_id: confirmMechanicId.value ? Number(confirmMechanicId.value) : null,
      email_message: confirmEmailMessage.value.trim() || null,
    })
    const orderCode = `RO-${String(confirmModalRow.value.id).padStart(4, '0')}`
    const email = data.email || {}
    if (email.status === 'sent') {
      confirmNotice.value = {
        type: 'success',
        text: `${orderCode} confirmed and confirmation email sent to ${email.recipient || confirmModalRow.value.customer?.email}.`,
      }
    } else if (email.status === 'logged') {
      confirmNotice.value = {
        type: 'info',
        text: `${orderCode} confirmed. Email logged for ${email.recipient || confirmModalRow.value.customer?.email} (MAIL_MAILER=log; configure Gmail SMTP in backend/.env for live Gmail delivery).`,
      }
    } else {
      confirmNotice.value = {
        type: 'error',
        text: `${orderCode} confirmed, but email failed: ${email.error || 'Unknown email error'}`,
      }
    }
    confirmModalRow.value = null
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to confirm appointment and send email.')
  } finally {
    saving.value = false
  }
}

function openStockModal(row) {
  stockModalRow.value = row
  stockChange.value = 1
  stockReason.value = 'Stock received'
  formError.value = ''
}

async function saveStockAdjustment() {
  if (!stockModalRow.value) return
  saving.value = true
  formError.value = ''
  try {
    await api.post(`/parts/${stockModalRow.value.id}/stock-adjustment`, {
      change: Number(stockChange.value),
      reason: stockReason.value,
    })
    stockModalRow.value = null
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to adjust stock.')
  } finally {
    saving.value = false
  }
}

function openReverseModal(row) {
  reverseModalRow.value = row
  reverseReason.value = ''
  formError.value = ''
}

async function saveReversal() {
  if (!reverseModalRow.value) return
  saving.value = true
  formError.value = ''
  try {
    await api.post(`/payments/${reverseModalRow.value.id}/reverse`, {
      reason: reverseReason.value,
    })
    reverseModalRow.value = null
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to reverse payment.')
  } finally {
    saving.value = false
  }
}

function exportCsv() {
  const cols = activeTab.value.columns
  const escape = (val) => `"${String(val ?? '').replace(/"/g, '""')}"`
  const header = cols.map((c) => escape(c.label)).join(',')
  const body = rows.value.map((r) => cols.map((c) => escape(cellText(r, c))).join(','))
  const blob = new Blob([[header, ...body].join('\n')], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `${activeTab.value.key}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

watch(
  () => route.meta.key,
  () => {
    activeTabIndex.value = 0
    searchQuery.value = route.query.search ? String(route.query.search) : ''
    fetchRecords(1)
  },
  { immediate: true }
)

watch(
  () => route.query.search,
  (val) => {
    if (val !== undefined) {
      searchQuery.value = String(val)
      fetchRecords(1)
    }
  }
)

watch(activeTabIndex, () => {
  fetchRecords(1)
})
</script>

<template>
  <div class="module-intro">
    <div>
      <small>CARREPAIR MODULE</small>
      <h2>{{ route.meta.title }}</h2>
      <p>{{ moduleDef.desc }}</p>
    </div>

    <button type="button" class="primary" @click="openCreateModal">
      <Plus />
      {{ activeTab.createLabel }}
    </button>
  </div>

  <div v-if="visibleTabs.length > 1" class="tabs">
    <button
      v-for="(tab, idx) in visibleTabs"
      :key="tab.key"
      type="button"
      class="tab-btn"
      :class="{ active: activeTabIndex === idx }"
      @click="activeTabIndex = idx"
    >
      {{ tab.label }}
    </button>
  </div>

  <div v-if="error" class="alert-banner">
    <span>{{ error }}</span>
    <button type="button" class="outline" @click="fetchRecords(pagination.current_page)">
      Retry
    </button>
  </div>

  <div
    v-if="confirmNotice"
    class="mb-4 flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm"
    :class="
      confirmNotice.type === 'success'
        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
        : confirmNotice.type === 'info'
          ? 'border-sky-200 bg-sky-50 text-sky-900'
          : 'border-rose-200 bg-rose-50 text-rose-800'
    "
  >
    <span>{{ confirmNotice.text }}</span>
    <button type="button" class="icon-btn" @click="confirmNotice = null">
      <X class="w-4 h-4" />
    </button>
  </div>

  <article class="panel">
    <div class="toolbar">
      <div>
        <h3>{{ activeTab.label }}</h3>
        <small>{{ pagination.total }} total records</small>
      </div>

      <div class="tools">
        <form class="search" @submit.prevent="fetchRecords(1)">
          <Search />
          <input v-model="searchQuery" placeholder="Search records..." />
        </form>
        <button type="button" class="outline" @click="fetchRecords(1)">
          Search
        </button>
        <button type="button" class="outline" :disabled="!rows.length" @click="exportCsv">
          <Download />
          Export CSV
        </button>
      </div>
    </div>

    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th v-for="col in activeTab.columns" :key="col.label">{{ col.label }}</th>
            <th>ACTIONS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id">
            <td v-for="col in activeTab.columns" :key="col.label">
              <span v-if="col.badge" class="badge" :class="badgeClass(cellText(row, col))">
                {{ cellText(row, col) }}
              </span>
              <template v-else>
                <b>{{ cellText(row, col) }}</b>
                <small v-if="cellSubText(row, col)">{{ cellSubText(row, col) }}</small>
              </template>
            </td>

            <td>
              <div class="row-actions">
                <button
                  v-if="canConfirmRow(row)"
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  @click="openConfirmModal(row)"
                >
                  <CheckCircle2 class="w-3.5 h-3.5" />
                  {{ row.status === 'Confirmed' ? 'Retry Email' : 'Confirm & Email' }}
                </button>

                <button
                  v-if="activeTab.supportsLineItems"
                  type="button"
                  class="icon-btn"
                  @click="lineItemsOrderId = row.id"
                >
                  <ClipboardList class="w-3.5 h-3.5" />
                  Items / Invoice
                </button>

                <button
                  v-if="activeTab.supportsStockAdjust"
                  type="button"
                  class="icon-btn"
                  @click="openStockModal(row)"
                >
                  <SlidersHorizontal class="w-3.5 h-3.5" />
                  Stock
                </button>

                <button
                  v-if="activeTab.supportsReceipt"
                  type="button"
                  class="icon-btn"
                  @click="receiptInvoiceId = row.id"
                >
                  <Printer class="w-3.5 h-3.5" />
                  Receipt
                </button>

                <button
                  v-if="activeTab.supportsReversal && !row.reversal"
                  type="button"
                  class="icon-btn danger"
                  @click="openReverseModal(row)"
                >
                  <RotateCcw class="w-3.5 h-3.5" />
                  Reverse
                </button>

                <button
                  v-if="hasMoreMenu"
                  type="button"
                  class="icon-btn"
                  style="padding: 5px 6px;"
                  aria-label="More actions"
                  title="Status, Edit, Delete"
                  @click.stop="toggleRowMenu(row, $event)"
                >
                  <MoreVertical class="w-4 h-4" />
                </button>

                <span v-if="row.reversal" class="text-xs text-slate-500">
                  {{ row.reversal.reason }}
                </span>
              </div>
            </td>
          </tr>

          <tr v-if="!loading && !rows.length">
            <td :colspan="activeTab.columns.length + 1" class="empty">
              No matching records found.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="table-foot">
      <span>
        Page {{ pagination.current_page }} of {{ pagination.last_page }} · {{ pagination.total }} records
      </span>
      <div class="row-actions">
        <button
          type="button"
          class="outline"
          :disabled="pagination.current_page <= 1 || loading"
          @click="fetchRecords(pagination.current_page - 1)"
        >
          Previous
        </button>
        <button
          type="button"
          class="outline"
          :disabled="pagination.current_page >= pagination.last_page || loading"
          @click="fetchRecords(pagination.current_page + 1)"
        >
          Next
        </button>
      </div>
    </div>
  </article>

  <!-- Create / Edit Modal -->
  <div v-if="modalOpen" class="modal-backdrop" @click.self="modalOpen = false">
    <form class="modal-card" @submit.prevent="saveRecord">
      <div class="modal-head">
        <h3>{{ editingId ? `Edit ${activeTab.label}` : activeTab.createLabel }}</h3>
        <button type="button" class="icon-btn" @click="modalOpen = false">
          <X class="w-4 h-4" />
        </button>
      </div>

      <div class="modal-body">
        <div v-if="formError" class="alert-banner">{{ formError }}</div>

        <template v-for="field in activeTab.fields" :key="field.name">
          <div v-if="!(editingId && field.createOnly)" class="field">
            <label :for="field.name">{{ field.label }}</label>

            <select
              v-if="field.type === 'select'"
              :id="field.name"
              v-model="formState[field.name]"
              :required="isFieldRequired(field)"
            >
              <option value="">Select...</option>
              <template v-if="field.options">
                <option v-for="opt in field.options" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </template>
              <template v-else>
                <option
                  v-for="item in filteredOptions(field)"
                  :key="item.id"
                  :value="item.id"
                >
                  {{ field.optionLabel(item) }}
                </option>
              </template>
            </select>

            <textarea
              v-else-if="field.type === 'textarea'"
              :id="field.name"
              v-model="formState[field.name]"
              :required="isFieldRequired(field)"
            />

            <label v-else-if="field.type === 'checkbox'" class="flex items-center gap-2 font-normal">
              <input :id="field.name" v-model="formState[field.name]" type="checkbox" />
              <span>{{ field.label }}</span>
            </label>

            <input
              v-else
              :id="field.name"
              v-model="formState[field.name]"
              :type="field.type"
              :step="field.step"
              :required="isFieldRequired(field)"
            />

            <span v-if="fieldErrors[field.name]" class="field-error">
              {{ fieldErrors[field.name][0] }}
            </span>
          </div>
        </template>
      </div>

      <div class="modal-foot">
        <button type="button" class="outline" @click="modalOpen = false">Cancel</button>
        <button type="submit" class="primary" :disabled="saving">
          {{ saving ? 'Saving...' : 'Save' }}
        </button>
      </div>
    </form>
  </div>

  <!-- Repair Status Modal -->
  <div v-if="statusModalRow" class="modal-backdrop" @click.self="statusModalRow = null">
    <form class="modal-card" @submit.prevent="saveStatus">
      <div class="modal-head">
        <h3>Update Repair Order Status</h3>
        <button type="button" class="icon-btn" @click="statusModalRow = null">
          <X class="w-4 h-4" />
        </button>
      </div>
      <div class="modal-body">
        <div v-if="formError" class="alert-banner">{{ formError }}</div>
        <div class="field">
          <label for="ro-status">Status</label>
          <select id="ro-status" v-model="statusValue" required>
            <option v-for="s in REPAIR_STATUSES" :key="s" :value="s">{{ s }}</option>
          </select>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="statusModalRow = null">Cancel</button>
        <button type="submit" class="primary" :disabled="saving">Update status</button>
      </div>
    </form>
  </div>

  <!-- Confirm Appointment & Send Email Modal -->
  <div v-if="confirmModalRow" class="modal-backdrop" @click.self="confirmModalRow = null">
    <form class="modal-card" @submit.prevent="saveConfirmAndEmail">
      <div class="modal-head">
        <h3>Confirm &amp; Send Email — RO-{{ String(confirmModalRow.id).padStart(4, '0') }}</h3>
        <button type="button" class="icon-btn" @click="confirmModalRow = null">
          <X class="w-4 h-4" />
        </button>
      </div>
      <div class="modal-body">
        <div v-if="formError" class="alert-banner">{{ formError }}</div>

        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 space-y-1">
          <div>
            <strong>Customer:</strong> {{ confirmModalRow.customer?.full_name || '—' }}
            <span class="text-slate-500">({{ confirmModalRow.customer?.email || 'No email' }})</span>
          </div>
          <div>
            <strong>Vehicle:</strong>
            {{ confirmModalRow.vehicle ? `${confirmModalRow.vehicle.make} ${confirmModalRow.vehicle.model} · ${confirmModalRow.vehicle.plate_no}` : '—' }}
          </div>
          <div>
            <strong>Availed Services:</strong>
            {{
              Array.isArray(confirmModalRow.services) && confirmModalRow.services.length
                ? confirmModalRow.services.map((s) => s.name).join(', ')
                : 'No services listed'
            }}
          </div>
        </div>

        <div class="field">
          <label for="confirm-mechanic">Assign Mechanic (Optional)</label>
          <select id="confirm-mechanic" v-model="confirmMechanicId">
            <option value="">Assign later</option>
            <option v-for="emp in relationOptions['/employees'] || []" :key="emp.id" :value="emp.id">
              {{ emp.full_name }} ({{ emp.position }})
            </option>
          </select>
        </div>

        <div class="field">
          <label for="confirm-email-msg">
            Note / Message to {{ confirmModalRow.customer?.email || 'Customer Email' }}
          </label>
          <textarea
            id="confirm-email-msg"
            v-model="confirmEmailMessage"
            rows="3"
            maxlength="1000"
            placeholder="Optional reminder or instructions for the customer..."
          />
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="confirmModalRow = null">Cancel</button>
        <button type="submit" class="primary" :disabled="saving || !confirmModalRow.customer?.email">
          <Send class="w-4 h-4" />
          {{ saving ? 'Sending...' : 'Confirm & Send Email' }}
        </button>
      </div>
    </form>
  </div>

  <!-- Stock Adjustment Modal -->
  <div v-if="stockModalRow" class="modal-backdrop" @click.self="stockModalRow = null">
    <form class="modal-card" @submit.prevent="saveStockAdjustment">
      <div class="modal-head">
        <h3>Adjust Stock — {{ stockModalRow.name }}</h3>
        <button type="button" class="icon-btn" @click="stockModalRow = null">
          <X class="w-4 h-4" />
        </button>
      </div>
      <div class="modal-body">
        <div v-if="formError" class="alert-banner">{{ formError }}</div>
        <p class="text-xs text-slate-600 m-0">
          Current stock: <strong>{{ stockModalRow.stock_qty }}</strong>
        </p>
        <div class="field">
          <label for="stock-change">Quantity Change (+ to add, - to deduct)</label>
          <input id="stock-change" v-model.number="stockChange" type="number" required />
        </div>
        <div class="field">
          <label for="stock-reason">Reason</label>
          <input id="stock-reason" v-model="stockReason" type="text" required />
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="stockModalRow = null">Cancel</button>
        <button type="submit" class="primary" :disabled="saving">Apply adjustment</button>
      </div>
    </form>
  </div>

  <!-- Audited Payment Reversal Modal -->
  <div v-if="reverseModalRow" class="modal-backdrop" @click.self="reverseModalRow = null">
    <form class="modal-card" @submit.prevent="saveReversal">
      <div class="modal-head">
        <h3>Reverse Payment PAY-{{ String(reverseModalRow.id).padStart(4, '0') }}</h3>
        <button type="button" class="icon-btn" @click="reverseModalRow = null">
          <X class="w-4 h-4" />
        </button>
      </div>
      <div class="modal-body">
        <div v-if="formError" class="alert-banner">{{ formError }}</div>
        <p class="text-xs text-slate-600 m-0">
          Posted payments cannot be deleted. Recording a reversal preserves audit history and recalculates the invoice balance.
        </p>
        <div class="field">
          <label for="reverse-reason">Reversal / Refund Reason</label>
          <input id="reverse-reason" v-model="reverseReason" type="text" required />
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="reverseModalRow = null">Cancel</button>
        <button type="submit" class="primary" :disabled="saving">Confirm Reversal</button>
      </div>
    </form>
  </div>

  <RepairOrderItemsModal
    :order-id="lineItemsOrderId"
    @close="lineItemsOrderId = null"
    @updated="fetchRecords(pagination.current_page)"
  />

  <InvoiceReceiptModal
    :invoice-id="receiptInvoiceId"
    @close="receiptInvoiceId = null"
  />

  <Teleport to="body">
    <div
      v-if="openMenuRow"
      class="fixed z-50 w-40 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg"
      :style="{
        top: `${menuPosition.top}px`,
        left: `${menuPosition.left}px`,
        transform: menuPosition.openUp ? 'translateY(-100%)' : 'none',
      }"
      @click.stop
    >
      <button
        v-if="activeTab.supportsStatusUpdate"
        type="button"
        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100"
        @click="handleMenuAction('status')"
      >
        <SlidersHorizontal class="w-3.5 h-3.5 text-slate-500" />
        Status
      </button>

      <button
        v-if="!activeTab.immutableRecords"
        type="button"
        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100"
        @click="handleMenuAction('edit')"
      >
        <Pencil class="w-3.5 h-3.5 text-slate-500" />
        Edit
      </button>

      <button
        v-if="!activeTab.immutableRecords"
        type="button"
        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-rose-600 hover:bg-rose-50"
        @click="handleMenuAction('delete')"
      >
        <Trash2 class="w-3.5 h-3.5" />
        Delete
      </button>
    </div>
  </Teleport>
</template>
