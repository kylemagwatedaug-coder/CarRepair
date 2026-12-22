<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import {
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
  Banknote,
  Receipt,
  Wallet,
  Clock,
  Send,
  History,
  X,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { formatCurrency, formatDate, formatInvoiceStatus, moduleDefinitions, PAYMENT_METHODS, REPAIR_STATUSES } from '@/config/modules'
import { getEmailSuggestion } from '@/utils/emailSuggestion'
import RepairOrderItemsModal from '@/components/RepairOrderItemsModal.vue'
import InvoiceReceiptModal from '@/components/InvoiceReceiptModal.vue'
import WalkInRegistrationModal from '@/components/WalkInRegistrationModal.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { notify } from '@/services/toast'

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
const statusFilter = ref('All')
const loading = ref(false)
const error = ref('')
const salesSummary = ref(null)

// Create / Edit modal state
const modalOpen = ref(false)
const walkInModalOpen = ref(false)
const modalTabOverride = ref(null)
const modalTab = computed(() => modalTabOverride.value || activeTab.value)
const editingId = ref(null)
const saving = ref(false)
const formError = ref('')
const fieldErrors = ref({})
const formState = reactive({})
const selectOptionState = reactive({})
const customSelectInput = reactive({})
const relationOptions = reactive({})

// Specialized modals
const statusModalRow = ref(null)
const statusValue = ref('Pending')

const confirmModalRow = ref(null)
const confirmMechanicId = ref('')
const confirmEmailMessage = ref('')
const confirmCollectPayment = ref(false)
const confirmPaymentAmount = ref('')
const confirmPaymentMethod = ref('Cash')
const confirmPaymentRef = ref('')
const confirmNotice = ref(null)
const deleteConfirmRow = ref(null)
const registrationReviewRow = ref(null)
const registrationReviewBusy = ref(false)

const canCollectConfirmPayment = computed(() =>
  ['admin', 'manager', 'cashier', 'service_advisor', 'staff'].includes(auth.user?.role)
)

const confirmExistingPayment = computed(() => {
  const inv = confirmModalRow.value?.invoice
  if (!inv || Number(inv.net_paid || 0) <= 0) return null
  const activePayments = (inv.payments || []).filter((p) => !p.reversal)
  const latest = activePayments[activePayments.length - 1] || null
  return {
    paid: Number(inv.net_paid || 0),
    balance: Number(inv.balance_due ?? 0),
    total: Number(inv.total || 0),
    status: inv.status,
    method: latest?.method || 'Online',
    reference_no: latest?.reference_no || '',
  }
})

const confirmOrderTotal = computed(() => {
  if (!confirmModalRow.value) return 0
  if (confirmModalRow.value.invoice) {
    return Number(confirmModalRow.value.invoice.balance_due ?? confirmModalRow.value.invoice.total ?? 0)
  }
  return Number(
    (
      Number(confirmModalRow.value.labor_total || 0) +
      Number(confirmModalRow.value.parts_total || 0)
    ).toFixed(2)
  )
})

const stockModalRow = ref(null)
const stockChange = ref(1)
const stockReason = ref('')
const stockHistory = ref([])
const stockHistoryLoading = ref(false)

const selectedPaymentInvoice = computed(() => {
  if (!modalOpen.value || modalTab.value?.key !== 'payments' || !formState.invoice_id) return null
  const list = relationOptions['/invoices'] || []
  return list.find((inv) => String(inv.id) === String(formState.invoice_id)) || null
})

const invoiceVatRate = ref(0)

const selectedInvoiceOrder = computed(() => {
  if (!modalOpen.value || modalTab.value?.key !== 'invoices' || editingId.value || !formState.repair_order_id) {
    return null
  }
  const list = relationOptions['/repair-orders'] || []
  return list.find((ro) => String(ro.id) === String(formState.repair_order_id)) || null
})

const invoicePreview = computed(() => {
  if (!modalOpen.value || modalTab.value?.key !== 'invoices' || editingId.value) return null
  const labor = Number(selectedInvoiceOrder.value?.labor_total || 0)
  const parts = Number(selectedInvoiceOrder.value?.parts_total || 0)
  const subtotal = Math.max(0, Number((labor + parts).toFixed(2)))
  const tax = Math.max(0, Number(formState.tax || 0))
  return {
    labor,
    parts,
    subtotal,
    tax,
    total: Math.max(0, Number((subtotal + tax).toFixed(2))),
  }
})

function applyVatToInvoice(rate) {
  invoiceVatRate.value = rate
  const subtotal = invoicePreview.value ? invoicePreview.value.subtotal : 0
  formState.tax = rate > 0 ? Number((subtotal * rate).toFixed(2)) : 0
}
const lineItemsOrderId = ref(null)
const receiptInvoiceId = ref(null)

const reverseModalRow = ref(null)
const reverseReason = ref('')

const vehicleHistoryRow = ref(null)
const vehicleHistoryData = ref(null)
const vehicleHistoryLoading = ref(false)

const vehicleHistoryStats = computed(() => {
  const orders = vehicleHistoryData.value?.repair_orders || []
  const completed = orders.filter((o) => o.status === 'Completed').length
  const totalSpent = orders
    .filter((o) => o.status !== 'Cancelled')
    .reduce((sum, o) => {
      const amount = o.invoice
        ? Number(o.invoice.total || 0)
        : Number(o.labor_total || 0) + Number(o.parts_total || 0)
      return sum + amount
    }, 0)

  return {
    totalJobs: orders.length,
    completed,
    totalSpent,
  }
})
// Customer Service History modal
const historyModalCustomer = ref(null)
const historyLoading = ref(false)

async function openCustomerHistory(row) {
  historyModalCustomer.value = { ...row, vehicles: [], repair_orders: [] }
  historyLoading.value = true
  try {
    const { data } = await api.get(`/customers/${row.id}`)
    historyModalCustomer.value = data
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load customer service history.')
    historyModalCustomer.value = null
  } finally {
    historyLoading.value = false
  }
}

// Row 3-dots action menu
const openMenuRow = ref(null)
const menuPosition = ref({ top: 0, left: 0, openUp: false })

function hasRoleAccess(roles) {
  const perm = activeTab.value?.requiresPermission
  if (perm && !auth.permissions?.[perm]) return false
  if (!roles || !roles.length) return true
  return roles.includes(auth.user?.role)
}

const canCreate = computed(() => hasRoleAccess(activeTab.value?.createRoles))
const canEditLineItems = computed(
  () => Boolean(activeTab.value?.supportsLineItems) && hasRoleAccess(activeTab.value?.editRoles)
)
const canUpdateStatusAction = computed(
  () => Boolean(activeTab.value?.supportsStatusUpdate) && hasRoleAccess(activeTab.value?.statusRoles)
)
const canAdjustStockAction = computed(
  () => Boolean(activeTab.value?.supportsStockAdjust) && hasRoleAccess(activeTab.value?.stockRoles)
)

function canEditRow() {
  return !activeTab.value?.immutableRecords && hasRoleAccess(activeTab.value?.editRoles)
}

function canDeleteRow(row) {
  if (activeTab.value?.immutableRecords) return false
  if (!hasRoleAccess(activeTab.value?.deleteRoles)) return false
  if (activeTab.value?.key === 'users' && row?.id === auth.user?.id) return false
  return true
}

function canReverseRow(row) {
  return (
    Boolean(activeTab.value?.supportsReversal) &&
    !row?.reversal &&
    hasRoleAccess(activeTab.value?.reverseRoles)
  )
}

function hasRowActionsMenu(row) {
  return canUpdateStatusAction.value || canEditRow() || canDeleteRow(row)
}

function canQuickPayRow(row) {
  return (
    Boolean(activeTab.value?.supportsQuickPay) &&
    ['Unpaid', 'Partially Paid'].includes(row?.status) &&
    Number(row?.balance_due ?? row?.total ?? 0) > 0 &&
    hasRoleAccess(activeTab.value?.quickPayRoles)
  )
}

function openReceiptModal(row) {
  const field = activeTab.value?.receiptField
  receiptInvoiceId.value = field ? row[field] : row.id
}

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
  if (['Active', 'Paid', 'Completed', 'Confirmed', 'Posted', 'Recorded', 'admin'].includes(value)) return 'good'
  if (['Pending', 'Pending approval', 'Waiting Approval', 'Partial', 'Partially Paid', 'manager', 'service_advisor'].includes(value))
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
  return (
    row.status === 'Pending' ||
    (row.status === 'Confirmed' && ['failed', 'logged', 'queued'].includes(row.email_status))
  )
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
    const params = {
      page,
      per_page: 15,
    }
    if (activeTab.value.statusFilters && statusFilter.value !== 'All') {
      params.status = statusFilter.value
    }
    const { data } = await api.get(activeTab.value.endpoint, { params })
    rows.value = data.data || []
    if (data.summary) {
      salesSummary.value = data.summary
    }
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

async function reviewRegistration(action) {
  const row = registrationReviewRow.value
  if (!row || registrationReviewBusy.value) return
  registrationReviewBusy.value = true
  try {
    await api.post(`/users/${row.id}/${action}-registration`)
    notify(action === 'approve' ? 'Account request approved.' : 'Account request rejected.', 'success')
    registrationReviewRow.value = null
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    notify(formatApiError(err, 'Unable to review this account request.'), 'error')
  } finally {
    registrationReviewBusy.value = false
  }
}

function isFieldVisible(field) {
  if (editingId.value && field.createOnly) return false
  if (field.roles && !field.roles.includes(auth.user?.role)) return false
  return true
}

async function loadSelectOptions(targetTab = modalTab.value) {
  const endpoints = [
    ...new Set(
      (targetTab?.fields || [])
        .filter((f) => isFieldVisible(f))
        .map((f) => f.optionEndpoint)
        .filter(Boolean)
    ),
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
  let list = relationOptions[field.optionEndpoint] || []
  if (field.dependsOn) {
    const parentVal = formState[field.dependsOn]
    if (parentVal) {
      list = list.filter((item) => String(item[field.dependsOn]) === String(parentVal))
    }
  }
  if (field.optionFilter) {
    list = list.filter((item) => field.optionFilter(item))
  }
  return list
}

function syncCustomFieldControls(targetTab = modalTab.value) {
  Object.keys(selectOptionState).forEach((k) => delete selectOptionState[k])
  Object.keys(customSelectInput).forEach((k) => delete customSelectInput[k])

  for (const field of targetTab?.fields || []) {
    if (field.type === 'select-or-custom') {
      const val = String(formState[field.name] ?? '')
      const allowed = (field.options || []).map((o) => o.value)
      if (!val) {
        selectOptionState[field.name] = ''
        customSelectInput[field.name] = ''
      } else if (allowed.includes(val)) {
        selectOptionState[field.name] = val
        customSelectInput[field.name] = ''
      } else {
        selectOptionState[field.name] = '__other__'
        customSelectInput[field.name] = val
      }
    } else if (field.type === 'vehicle-model') {
      const val = String(formState[field.name] ?? '')
      const parentVal = String(formState[field.dependsOn] ?? '')
      const models = field.modelMap?.[parentVal] || []
      if (!val) {
        selectOptionState[field.name] = parentVal && !models.length ? '__other__' : ''
        customSelectInput[field.name] = ''
      } else if (models.includes(val)) {
        selectOptionState[field.name] = val
        customSelectInput[field.name] = ''
      } else {
        selectOptionState[field.name] = '__other__'
        customSelectInput[field.name] = val
      }
    }
  }
}

function getModelOptions(field) {
  const parentVal = String(formState[field.dependsOn] ?? '')
  return field.modelMap?.[parentVal] || []
}

function onSelectOrCustomChange(field) {
  const chosen = selectOptionState[field.name]
  if (chosen === '__other__') {
    formState[field.name] = (customSelectInput[field.name] || '').trim()
  } else {
    customSelectInput[field.name] = ''
    formState[field.name] = chosen
  }

  if (field.name === 'make') {
    const modelField = modalTab.value.fields.find((f) => f.type === 'vehicle-model')
    if (modelField) {
      const models = modelField.modelMap?.[formState.make] || []
      if (!models.length && formState.make) {
        selectOptionState[modelField.name] = '__other__'
        formState[modelField.name] = (customSelectInput[modelField.name] || '').trim()
      } else if (!models.includes(selectOptionState[modelField.name])) {
        selectOptionState[modelField.name] = ''
        customSelectInput[modelField.name] = ''
        formState[modelField.name] = ''
      }
    }
  }
}

function onCustomTextInput(field) {
  if (selectOptionState[field.name] === '__other__' || (field.type === 'vehicle-model' && !getModelOptions(field).length)) {
    formState[field.name] = (customSelectInput[field.name] || '').trim()
  }
}

function closeFormModal() {
  modalOpen.value = false
  modalTabOverride.value = null
}

async function openCreateModal() {
  modalTabOverride.value = null
  editingId.value = null
  formError.value = ''
  fieldErrors.value = {}
  invoiceVatRate.value = 0

  Object.keys(formState).forEach((k) => delete formState[k])
  for (const field of modalTab.value.fields) {
    formState[field.name] = field.default ?? ''
  }
  syncCustomFieldControls(modalTab.value)

  await loadSelectOptions(modalTab.value)
  modalOpen.value = true
}

async function openQuickPayModal(invoiceRow) {
  const paymentsTab = moduleDef.value.tabs.find((t) => t.key === 'payments')
  if (!paymentsTab) return

  modalTabOverride.value = paymentsTab
  editingId.value = null
  formError.value = ''
  fieldErrors.value = {}

  Object.keys(formState).forEach((k) => delete formState[k])
  for (const field of paymentsTab.fields) {
    formState[field.name] = field.default ?? ''
  }
  syncCustomFieldControls(paymentsTab)

  await loadSelectOptions(paymentsTab)
  const invList = relationOptions['/invoices'] || []
  if (!invList.some((item) => item.id === invoiceRow.id)) {
    relationOptions['/invoices'] = [invoiceRow, ...invList]
  }
  formState.invoice_id = invoiceRow.id
  formState.amount = Number(invoiceRow.balance_due ?? invoiceRow.total ?? 0)
  modalOpen.value = true
}

const editingRowSnapshot = ref(null)

async function openEditModal(row) {
  modalTabOverride.value = null
  editingId.value = row.id
  editingRowSnapshot.value = row
  formError.value = ''
  fieldErrors.value = {}

  Object.keys(formState).forEach((k) => delete formState[k])
  for (const field of modalTab.value.fields) {
    if (!isFieldVisible(field)) continue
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
  syncCustomFieldControls(modalTab.value)

  await loadSelectOptions(modalTab.value)
  modalOpen.value = true
}

function buildPayload() {
  const payload = {}
  for (const field of modalTab.value.fields) {
    if (!isFieldVisible(field)) continue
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
  const targetTab = modalTab.value
  const wasQuickPay = Boolean(modalTabOverride.value && targetTab.key === 'payments')
  try {
    const payload = buildPayload()
    const baseEndpoint = targetTab.endpoint.split('?')[0]
    if (editingId.value) {
      await api.put(`${baseEndpoint}/${editingId.value}`, payload)
    } else {
      await api.post(baseEndpoint, payload)
    }
    closeFormModal()
    if (!wasQuickPay) notify(`${targetTab.label} ${editingId.value ? 'updated' : 'created'} successfully.`, 'success')
    if (wasQuickPay) {
      confirmNotice.value = {
        type: 'success',
        text: `Payment of ${formatCurrency(payload.amount)} recorded for INV-${String(payload.invoice_id).padStart(4, '0')}.`,
      }
    }
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to save record.')
    notify(formError.value, 'error')
    fieldErrors.value = err?.response?.data?.errors || {}
  } finally {
    saving.value = false
  }
}

async function deleteRecord(row) {
  deleteConfirmRow.value = row
}

async function confirmDeleteRecord() {
  const row = deleteConfirmRow.value
  if (!row) return
  error.value = ''
  try {
    const baseEndpoint = activeTab.value.endpoint.split('?')[0]
    await api.delete(`${baseEndpoint}/${row.id}`)
    deleteConfirmRow.value = null
    notify(`${activeTab.value.label} record deleted.`, 'success')
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    error.value = formatApiError(err, 'Unable to delete record.')
    notify(error.value, 'error')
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
    const orderCode = `RO-${String(statusModalRow.value.id).padStart(4, '0')}`
    const { data } = await api.patch(`/repair-orders/${statusModalRow.value.id}/status`, {
      status: statusValue.value,
    })
    if (data.email?.status === 'sent') {
      confirmNotice.value = {
        type: 'success',
        text: `${orderCode} marked as ${statusValue.value} and email sent to ${data.email.recipient}.`,
      }
    } else if (data.email?.status === 'queued') {
      confirmNotice.value = {
        type: 'success',
        text: `${orderCode} marked as ${statusValue.value}. Notification email queued for ${data.email.recipient}.`,
      }
    } else if (data.email?.status === 'logged') {
      confirmNotice.value = {
        type: 'info',
        text: `${orderCode} marked as ${statusValue.value}. Email saved to workshop log for ${data.email.recipient} (live email sending is currently off).`,
      }
    } else if (data.email?.status === 'failed') {
      confirmNotice.value = {
        type: 'error',
        text: `${orderCode} marked as ${statusValue.value}, but email notification failed: ${data.email.error || 'Unknown error'}`,
      }
    }
    statusModalRow.value = null
    await fetchRecords(pagination.value.current_page)
  } catch (err) {
    formError.value = formatApiError(err, 'Unable to update status.')
  } finally {
    saving.value = false
  }
}

const confirmModalAvailableMechanics = computed(() =>
  (relationOptions['/employees/mechanics'] || []).filter((emp) => emp.available)
)
const confirmModalUnavailableMechanics = computed(() =>
  (relationOptions['/employees/mechanics'] || []).filter((emp) => !emp.available)
)

async function openConfirmModal(row) {
  confirmModalRow.value = row
  confirmMechanicId.value = row.mechanic_id || ''
  confirmEmailMessage.value = buildDefaultEmailNote(row)
  confirmCollectPayment.value = false
  confirmPaymentAmount.value = ''
  confirmPaymentMethod.value = 'Cash'
  confirmPaymentRef.value = ''
  formError.value = ''
  try {
    const params = {}
    if (row.appointment_at) {
      const normalized = String(row.appointment_at).replace('T', ' ')
      params.date = normalized.slice(0, 10)
      params.time_slot = normalized.slice(11, 16)
    }
    const { data } = await api.get('/employees/mechanics', { params })
    relationOptions['/employees/mechanics'] = data.data || []
  } catch {
    relationOptions['/employees/mechanics'] = []
  }
}

async function saveConfirmAndEmail() {
  if (!confirmModalRow.value) return
  saving.value = true
  formError.value = ''
  try {
    const payload = {
      mechanic_id: confirmMechanicId.value ? Number(confirmMechanicId.value) : null,
      email_message: confirmEmailMessage.value.trim() || null,
    }
    const parsedPayment = Number(confirmPaymentAmount.value || 0)
    if (confirmCollectPayment.value && parsedPayment > 0) {
      payload.payment_amount = parsedPayment
      payload.payment_method = confirmPaymentMethod.value
      payload.payment_reference_no = confirmPaymentRef.value.trim() || null
    }
    const { data } = await api.post(`/repair-orders/${confirmModalRow.value.id}/confirm`, payload)
    const orderCode = `RO-${String(confirmModalRow.value.id).padStart(4, '0')}`
    const email = data.email || {}
    const paymentNote =
      confirmCollectPayment.value && parsedPayment > 0
        ? ` Payment of ${formatCurrency(parsedPayment)} recorded.`
        : ''
    if (email.status === 'sent') {
      confirmNotice.value = {
        type: 'success',
        text: `${orderCode} confirmed and confirmation email sent to ${email.recipient || confirmModalRow.value.customer?.email}.${paymentNote}`,
      }
    } else if (email.status === 'queued') {
      confirmNotice.value = {
        type: 'success',
        text: `${orderCode} confirmed. Confirmation email queued for ${email.recipient || confirmModalRow.value.customer?.email}.${paymentNote}`,
      }
    } else if (email.status === 'logged') {
      confirmNotice.value = {
        type: 'info',
        text: `${orderCode} confirmed. Email saved to workshop log for ${email.recipient || confirmModalRow.value.customer?.email} (live email sending is currently off).${paymentNote}`,
      }
    } else {
      confirmNotice.value = {
        type: 'error',
        text: `${orderCode} confirmed, but email failed: ${email.error || 'Unknown email error'}.${paymentNote}`,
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

async function openStockModal(row) {
  stockModalRow.value = row
  stockChange.value = 1
  stockReason.value = 'Stock received'
  formError.value = ''
  stockHistory.value = []
  stockHistoryLoading.value = true
  try {
    const { data } = await api.get(`/parts/${row.id}/stock-adjustments`)
    stockHistory.value = data.data || []
  } catch {
    stockHistory.value = []
  } finally {
    stockHistoryLoading.value = false
  }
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

async function openVehicleHistoryModal(row) {
  vehicleHistoryRow.value = row
  vehicleHistoryData.value = null
  vehicleHistoryLoading.value = true
  try {
    const { data } = await api.get(`/vehicles/${row.id}`)
    vehicleHistoryData.value = data
  } catch {
    vehicleHistoryData.value = null
  } finally {
    vehicleHistoryLoading.value = false
  }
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
    const requestedTabIndex = visibleTabs.value.findIndex((tab) => tab.key === route.query.tab)
    activeTabIndex.value = requestedTabIndex >= 0 ? requestedTabIndex : 0
    statusFilter.value = 'All'
    salesSummary.value = null
    fetchRecords(1)
  },
  { immediate: true }
)

watch(
  () => route.query.tab,
  (tab) => {
    if (!tab) return
    const requestedTabIndex = visibleTabs.value.findIndex((item) => item.key === tab)
    if (requestedTabIndex >= 0) activeTabIndex.value = requestedTabIndex
  },
  { immediate: true }
)

watch(activeTabIndex, () => {
  statusFilter.value = 'All'
  fetchRecords(1)
})

watch(
  () => formState.invoice_id,
  (invoiceId) => {
    if (!modalOpen.value || editingId.value || modalTab.value?.key !== 'payments' || !invoiceId) return
    const inv = (relationOptions['/invoices'] || []).find(
      (item) => String(item.id) === String(invoiceId)
    )
    if (inv) {
      formState.amount = Number(inv.balance_due ?? inv.total ?? 0)
    }
  }
)

watch(
  () => formState.repair_order_id,
  (orderId) => {
    if (!modalOpen.value || editingId.value || modalTab.value?.key !== 'invoices') return
    if (!orderId) {
      formState.subtotal = ''
      formState.tax = 0
      return
    }
    const order = (relationOptions['/repair-orders'] || []).find(
      (item) => String(item.id) === String(orderId)
    )
    if (!order) return
    const subtotal = Number((Number(order.labor_total || 0) + Number(order.parts_total || 0)).toFixed(2))
    formState.subtotal = subtotal
    formState.tax = invoiceVatRate.value > 0 ? Number((subtotal * invoiceVatRate.value).toFixed(2)) : 0
  }
)
</script>

<template>
  <WalkInRegistrationModal v-if="walkInModalOpen" @close="walkInModalOpen = false" @created="fetchRecords(1)" />
  <ConfirmDialog
    :open="!!deleteConfirmRow"
    title="Delete this record?"
    message="This will remove the selected record from the workshop system. This action cannot be undone."
    :detail="deleteConfirmRow ? `${activeTab.label} · Record #${deleteConfirmRow.id}` : ''"
    confirm-label="Delete record"
    danger
    @cancel="deleteConfirmRow = null"
    @confirm="confirmDeleteRecord"
  />
  <ConfirmDialog
    :open="!!registrationReviewRow"
    title="Reject account request?"
    message="This person will not be able to sign in with this account."
    :detail="registrationReviewRow ? `${registrationReviewRow.name} · ${registrationReviewRow.email}` : ''"
    confirm-label="Reject request"
    :busy="registrationReviewBusy"
    danger
    @cancel="registrationReviewRow = null"
    @confirm="reviewRegistration('reject')"
  />
  <div class="module-intro">
    <p class="module-description">{{ moduleDef.desc }}</p>

    <div class="tools">
      <button type="button" class="outline" :disabled="!rows.length" @click="exportCsv">
        <Download />
        Export CSV
      </button>
      <button v-if="route.meta.key === 'repairs' && canCreate" type="button" class="primary" @click="walkInModalOpen = true">Register Walk-in Customer</button>
      <button v-if="canCreate" type="button" class="primary" @click="openCreateModal">
        <Plus />
        {{ activeTab.createLabel }}
      </button>
    </div>
  </div>

  <div v-if="route.meta.key === 'sales' && salesSummary" class="stats mb-4">
    <article class="stat">
      <div>
        Total Billed
        <span><Receipt /></span>
      </div>
      <strong>{{ formatCurrency(salesSummary.total_billed) }}</strong>
      <small>Active (non-void) invoices</small>
    </article>

    <article class="stat">
      <div>
        Net Collected
        <span><Wallet /></span>
      </div>
      <strong>{{ formatCurrency(salesSummary.net_collected) }}</strong>
      <small>Recorded payments less reversals</small>
    </article>

    <article class="stat">
      <div>
        Outstanding Balance
        <span><Banknote /></span>
      </div>
      <strong>{{ formatCurrency(salesSummary.outstanding_balance) }}</strong>
      <small>Remaining collectible receivables</small>
    </article>

    <article class="stat">
      <div>
        Unpaid / Partial
        <span><Clock /></span>
      </div>
      <strong>{{ salesSummary.unpaid_partial_count }}</strong>
      <small>Invoices awaiting full payment</small>
    </article>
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
        <small class="record-count">
          <span v-if="loading" class="loading-spinner" aria-hidden="true"></span>
          {{ loading ? 'Loading records…' : `${pagination.total} total records` }}
        </small>
      </div>

      <div class="tools">
        <form class="search" @submit.prevent="fetchRecords(1)">
          <Search />
          <input v-model="searchQuery" :placeholder="activeTab.searchPlaceholder || 'Search records...'" />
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
    <div
      v-if="activeTab.statusFilters"
      class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 bg-slate-50/70"
    >
      <div class="flex flex-wrap items-center gap-1.5">
        <button
          v-for="statusOpt in activeTab.statusFilters"
          :key="statusOpt"
          type="button"
          class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition"
          :class="
            statusFilter === statusOpt
              ? 'border-slate-900 bg-slate-900 text-white'
              : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'
          "
          @click="statusFilter = statusOpt; fetchRecords(1)"
        >
          {{ statusOpt }}
        </button>
      </div>

      <span class="text-xs font-medium text-slate-500">
        {{ activeTab.label }} · {{ pagination.total }} records
      </span>
    </div>

    <div
      v-else
      class="flex items-center justify-between border-b border-slate-100 px-4 py-3"
    >
      <h3 class="text-sm font-bold text-slate-900 m-0">{{ activeTab.label }}</h3>
      <span class="text-xs font-medium text-slate-500">{{ pagination.total }} total records</span>
      <button
        v-if="activeTab.supportsMineFilter && auth.user?.role !== 'mechanic'"
        type="button"
        class="rounded-lg border px-3 py-1 text-xs font-semibold transition"
        :class="
          mineOnly
            ? 'border-rose-600 bg-rose-50 text-rose-700'
            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'
        "
        @click="mineOnly = !mineOnly; fetchRecords(1)"
      >
        {{ mineOnly ? 'Showing: My Assigned Jobs' : 'My Assigned Jobs' }}
      </button>
      <span
        v-else-if="activeTab.supportsMineFilter && auth.user?.role === 'mechanic'"
        class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700"
      >
        Assigned to {{ auth.user?.name }}
      </span>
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
                <template v-if="activeTab.key === 'users' && row.registration_status === 'pending' && auth.user?.role === 'admin'">
                  <button
                    type="button"
                    class="icon-btn"
                    style="border-color:#16a34a;color:#15803d;background:#f0fdf4;"
                    :disabled="registrationReviewBusy"
                    @click="registrationReviewRow = row; reviewRegistration('approve')"
                  >
                    <CheckCircle2 class="w-3.5 h-3.5" /> Approve
                  </button>
                  <button
                    type="button"
                    class="icon-btn danger"
                    :disabled="registrationReviewBusy"
                    @click="registrationReviewRow = row"
                  >
                    <X class="w-3.5 h-3.5" /> Reject
                  </button>
                </template>
                <button
                  v-if="activeTab.supportsServiceHistory"
                  type="button"
                  class="icon-btn"
                  @click="openCustomerHistory(row)"
                >
                  <History class="w-3.5 h-3.5" />
                  History
                </button>

                <button
                  v-if="canConfirmRow(row)"
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  :title="row.status === 'Confirmed' ? 'Retry confirmation email' : 'Confirm appointment & send email'"
                  @click="openConfirmModal(row)"
                >
                  <CheckCircle2 class="w-3.5 h-3.5" />
                  {{ row.status === 'Confirmed' ? 'Resend' : 'Confirm' }}
                </button>

                <button
                  v-if="canEditLineItems"
                  type="button"
                  class="icon-btn"
                  title="Services, Parts & Billing"
                  @click="lineItemsOrderId = row.id"
                >
                  <ClipboardList class="w-3.5 h-3.5" />
                  Items
                </button>

                <button
                  v-if="canAdjustStockAction"
                  type="button"
                  class="icon-btn"
                  @click="openStockModal(row)"
                >
                  <SlidersHorizontal class="w-3.5 h-3.5" />
                  Stock
                </button>

                <button
                  v-if="canQuickPayRow(row)"
                  type="button"
                  class="icon-btn"
                  style="border-color: #16a34a; color: #15803d; background: #f0fdf4;"
                  @click="openQuickPayModal(row)"
                >
                  <Banknote class="w-3.5 h-3.5" />
                  Pay Now
                </button>

                <button
                  v-if="activeTab.supportsVehicleHistory"
                  type="button"
                  class="icon-btn"
                  title="View repair & service history"
                  @click="openVehicleHistoryModal(row)"
                >
                  <Clock class="w-3.5 h-3.5" />
                  History
                </button>

                <button
                  v-if="activeTab.supportsReceipt"
                  type="button"
                  class="icon-btn"
                  @click="openReceiptModal(row)"
                >
                  <Printer class="w-3.5 h-3.5" />
                  Receipt
                </button>

                <button
                  v-if="canReverseRow(row)"
                  type="button"
                  class="icon-btn danger"
                  @click="openReverseModal(row)"
                >
                  <RotateCcw class="w-3.5 h-3.5" />
                  Reverse
                </button>

                <button
                  v-if="hasRowActionsMenu(row)"
                  type="button"
                  class="icon-btn"
                  style="padding: 5px 6px;"
                  aria-label="More actions"
                  title="Actions"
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

    <div v-if="pagination.last_page > 1" class="table-foot">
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
  <div v-if="modalOpen" class="modal-backdrop" @click.self="closeFormModal">
    <form class="modal-card" @submit.prevent="saveRecord">
      <div class="modal-head">
        <h3>{{ editingId ? `Edit ${modalTab.label}` : modalTab.createLabel }}</h3>
        <button type="button" class="icon-btn" @click="closeFormModal">
          <X class="w-4 h-4" />
        </button>
      </div>

      <div class="modal-body">
        <div v-if="formError" class="alert-banner">{{ formError }}</div>

        <div
          v-if="editingId && auth.user?.role === 'mechanic' && editingRowSnapshot"
          class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 space-y-1"
        >
          <div>
            <strong>Order:</strong> RO-{{ String(editingRowSnapshot.id).padStart(4, '0') }}
            · <strong>Customer:</strong> {{ editingRowSnapshot.customer?.full_name || '—' }}
          </div>
          <div>
            <strong>Vehicle:</strong>
            {{
              editingRowSnapshot.vehicle
                ? `${editingRowSnapshot.vehicle.make} ${editingRowSnapshot.vehicle.model} (${editingRowSnapshot.vehicle.plate_no})`
                : '—'
            }}
          </div>
          <div v-if="(editingRowSnapshot.services || []).length">
            <strong>Requested Services:</strong>
            {{ editingRowSnapshot.services.map((s) => s.name).join(', ') }}
          </div>
        </div>

        <div
          v-if="editingId && modalTab.supportsLineItems"
          class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600"
        >
          Labor and parts totals are automatically calculated from <strong>Items / Invoice</strong>.
        </div>

        <template v-for="field in modalTab.fields" :key="field.name">
          <div v-if="isFieldVisible(field)" class="field">
            <label :for="field.name">{{ field.label }}</label>

            <select
              v-if="field.type === 'select'"
              :id="field.name"
              v-model="formState[field.name]"
              :required="isFieldRequired(field)"
            >
              <option value="">Select...</option>
              <template v-if="!editingId && field.createOptions">
                <option v-for="opt in field.createOptions" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </template>
              <template v-else-if="field.options">
                <option v-for="opt in field.options" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </template>
              <template v-else>
                <option
                  v-for="item in filteredOptions(field)"
                  :key="item.id"
                  :value="item.id"
                  :disabled="field.optionDisabled ? field.optionDisabled(item, formState[field.name]) : false"
                >
                  {{ field.optionLabel(item) }}
                </option>
              </template>
            </select>

            <template v-else-if="field.type === 'select-or-custom'">
              <select
                :id="field.name"
                v-model="selectOptionState[field.name]"
                :required="isFieldRequired(field)"
                @change="onSelectOrCustomChange(field)"
              >
                <option value="">Select...</option>
                <option v-for="opt in field.options || []" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
                <option value="__other__">Other (Specify)</option>
              </select>
              <input
                v-if="selectOptionState[field.name] === '__other__'"
                v-model="customSelectInput[field.name]"
                type="text"
                class="mt-2"
                :placeholder="`Specify ${field.label.toLowerCase()}`"
                :required="isFieldRequired(field)"
                @input="onCustomTextInput(field)"
              />
            </template>

            <template v-else-if="field.type === 'vehicle-model'">
              <input
                v-if="formState[field.dependsOn] && !getModelOptions(field).length"
                :id="field.name"
                v-model="customSelectInput[field.name]"
                type="text"
                placeholder="Enter vehicle model"
                :required="isFieldRequired(field)"
                @input="onCustomTextInput(field)"
              />
              <template v-else>
                <select
                  :id="field.name"
                  v-model="selectOptionState[field.name]"
                  :disabled="!formState[field.dependsOn]"
                  :required="isFieldRequired(field)"
                  @change="onSelectOrCustomChange(field)"
                >
                  <option value="">
                    {{ formState[field.dependsOn] ? `Select ${formState[field.dependsOn]} model` : 'Select make first' }}
                  </option>
                  <option v-for="m in getModelOptions(field)" :key="m" :value="m">
                    {{ m }}
                  </option>
                  <option v-if="formState[field.dependsOn]" value="__other__">Other (Specify model)</option>
                </select>
                <input
                  v-if="selectOptionState[field.name] === '__other__'"
                  v-model="customSelectInput[field.name]"
                  type="text"
                  class="mt-2"
                  placeholder="Specify vehicle model"
                  :required="isFieldRequired(field)"
                  @input="onCustomTextInput(field)"
                />
              </template>
            </template>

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
              :readonly="Boolean(field.readonly)"
              :class="{ 'bg-slate-100 text-slate-700 cursor-not-allowed': field.readonly }"
              :required="isFieldRequired(field)"
            />

            <span v-if="fieldErrors[field.name]" class="field-error">
              {{ fieldErrors[field.name][0] }}
            </span>

            <div
              v-if="field.type === 'email' && getEmailSuggestion(formState[field.name])"
              class="mt-1.5 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs text-amber-900"
            >
              <span>
                Did you mean
                <strong>{{ getEmailSuggestion(formState[field.name]).suggestedEmail }}</strong>?
              </span>
              <button
                type="button"
                class="rounded-md border border-amber-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-amber-900 hover:border-amber-600"
                @click="formState[field.name] = getEmailSuggestion(formState[field.name]).suggestedEmail"
              >
                Use @{{ getEmailSuggestion(formState[field.name]).suggestedDomain }}
              </button>
            </div>

            <div
              v-if="field.name === 'repair_order_id' && selectedInvoiceOrder && invoicePreview"
              class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs text-slate-700 space-y-1"
            >
              <div class="flex items-center justify-between text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                <span>Read-Only Breakdown</span>
                <span>RO-{{ String(selectedInvoiceOrder.id).padStart(4, '0') }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span>Labor Total</span>
                <strong>{{ formatCurrency(invoicePreview.labor) }}</strong>
              </div>
              <div class="flex items-center justify-between">
                <span>Parts Total</span>
                <strong>{{ formatCurrency(invoicePreview.parts) }}</strong>
              </div>
              <div class="flex items-center justify-between border-t border-slate-200 pt-1 text-slate-900">
                <span class="font-semibold">Subtotal</span>
                <strong class="font-extrabold">{{ formatCurrency(invoicePreview.subtotal) }}</strong>
              </div>
            </div>

            <div
              v-if="field.name === 'tax' && invoicePreview"
              class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 space-y-2"
            >
              <div class="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  :class="[
                    'rounded-md border px-2.5 py-1 text-[11px] font-semibold',
                    invoiceVatRate === 0
                      ? 'border-slate-900 bg-slate-900 text-white'
                      : 'border-slate-300 bg-white text-slate-600 hover:border-slate-900',
                  ]"
                  @click="applyVatToInvoice(0)"
                >
                  No Tax (0%)
                </button>
                <button
                  type="button"
                  :class="[
                    'rounded-md border px-2.5 py-1 text-[11px] font-semibold',
                    invoiceVatRate === 0.12
                      ? 'border-slate-900 bg-slate-900 text-white'
                      : 'border-slate-300 bg-white text-slate-700 hover:border-slate-900',
                  ]"
                  @click="applyVatToInvoice(0.12)"
                >
                  Apply 12% VAT
                </button>
              </div>
              <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-1.5">
                <span>
                  Subtotal: <strong>{{ formatCurrency(invoicePreview.subtotal) }}</strong>
                  · Tax: <strong>{{ formatCurrency(invoicePreview.tax) }}</strong>
                </span>
                <span class="text-slate-900 font-extrabold">
                  Total Payable: {{ formatCurrency(invoicePreview.total) }}
                </span>
              </div>
            </div>

            <div
              v-if="field.name === 'invoice_id' && selectedPaymentInvoice"
              class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 flex flex-wrap items-center justify-between gap-2"
            >
              <span>
                Invoice Total: <strong>{{ formatCurrency(selectedPaymentInvoice.total) }}</strong>
                · Paid: <strong>{{ formatCurrency(selectedPaymentInvoice.net_paid ?? 0) }}</strong>
              </span>
              <span class="text-rose-700 font-semibold">
                Remaining Balance: {{ formatCurrency(selectedPaymentInvoice.balance_due ?? selectedPaymentInvoice.total) }}
              </span>
            </div>
          </div>
        </template>
      </div>

      <div class="modal-foot">
        <button type="button" class="outline" @click="closeFormModal">Cancel</button>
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

        <div v-if="confirmModalRow.mechanic" class="field">
          <label>Assigned Mechanic</label>
          <div class="rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 text-sm font-semibold text-slate-800 flex items-center justify-between gap-2">
            <span>{{ confirmModalRow.mechanic.full_name }} ({{ confirmModalRow.mechanic.position }})</span>
            <span class="text-[11px] font-medium text-slate-500">Selected on booking</span>
          </div>
        </div>

        <div v-else class="field">
          <label for="confirm-mechanic">Assign Mechanic</label>
          <select id="confirm-mechanic" v-model="confirmMechanicId">
            <option value="">Assign later</option>
            <optgroup v-if="confirmModalAvailableMechanics.length" label="Available Mechanics">
              <option v-for="emp in confirmModalAvailableMechanics" :key="emp.id" :value="emp.id">
                {{ emp.full_name }} — {{ emp.position }} (Available)
              </option>
            </optgroup>
            <optgroup v-if="confirmModalUnavailableMechanics.length" label="Not Available Mechanics">
              <option
                v-for="emp in confirmModalUnavailableMechanics"
                :key="emp.id"
                :value="emp.id"
                :disabled="String(emp.id) !== String(confirmMechanicId)"
              >
                {{ emp.full_name }} — {{ emp.position }} ({{ emp.availability_label || 'Not Available' }})
              </option>
            </optgroup>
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

        <div
          v-if="confirmExistingPayment"
          class="rounded-xl border border-emerald-200 bg-emerald-50/80 p-3 text-xs text-emerald-900 space-y-1"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <strong>Online Payment Recorded: {{ formatCurrency(confirmExistingPayment.paid) }}</strong>
            <span class="badge good">
              {{ confirmExistingPayment.balance > 0 ? '50% Downpayment Paid' : 'Fully Paid Online' }}
            </span>
          </div>
          <div class="text-emerald-800">
            Method: <strong>{{ confirmExistingPayment.method }}</strong>
            <span v-if="confirmExistingPayment.reference_no">
              · Ref: <strong>{{ confirmExistingPayment.reference_no }}</strong>
            </span>
          </div>
          <div class="text-emerald-800">
            Remaining Balance: <strong>{{ formatCurrency(confirmExistingPayment.balance) }}</strong>
            <span class="text-emerald-700">(of {{ formatCurrency(confirmExistingPayment.total) }})</span>
          </div>
        </div>

        <div
          v-if="canCollectConfirmPayment && confirmOrderTotal > 0"
          class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2.5"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
              <input v-model="confirmCollectPayment" type="checkbox" />
              <span>
                {{
                  confirmExistingPayment
                    ? 'Record Additional / Remaining Payment'
                    : 'Record Partial / Initial Payment (Optional)'
                }}
              </span>
            </label>
            <span class="text-xs font-semibold text-slate-600">
              {{ confirmExistingPayment ? 'Balance Due:' : 'Total Due:' }}
              <strong class="text-slate-900">{{ formatCurrency(confirmOrderTotal) }}</strong>
            </span>
          </div>

          <div v-if="confirmCollectPayment" class="space-y-2 border-t border-slate-200 pt-2">
            <div class="flex flex-wrap items-center gap-2">
              <button
                type="button"
                class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:border-slate-900"
                @click="confirmPaymentAmount = Number((confirmOrderTotal * 0.5).toFixed(2))"
              >
                50% Partial ({{ formatCurrency(confirmOrderTotal * 0.5) }})
              </button>
              <button
                type="button"
                class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:border-slate-900"
                @click="confirmPaymentAmount = confirmOrderTotal"
              >
                Full Paid ({{ formatCurrency(confirmOrderTotal) }})
              </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
              <div class="field">
                <label for="confirm-pay-amt">Amount (₱)</label>
                <input
                  id="confirm-pay-amt"
                  v-model.number="confirmPaymentAmount"
                  type="number"
                  step="0.01"
                  min="0.01"
                  :max="confirmOrderTotal"
                  placeholder="e.g. 500"
                  required
                />
              </div>
              <div class="field">
                <label for="confirm-pay-method">Method</label>
                <select id="confirm-pay-method" v-model="confirmPaymentMethod">
                  <option v-for="m in PAYMENT_METHODS" :key="m" :value="m">{{ m }}</option>
                </select>
              </div>
              <div class="field">
                <label for="confirm-pay-ref">Reference No.</label>
                <input
                  id="confirm-pay-ref"
                  v-model="confirmPaymentRef"
                  type="text"
                  placeholder="Optional"
                />
              </div>
            </div>

            <div class="flex items-center justify-between text-xs text-slate-600">
              <span>
                Status after save:
                <strong>
                  {{ Number(confirmPaymentAmount || 0) >= confirmOrderTotal ? 'Paid' : 'Partial' }}
                </strong>
              </span>
              <span>
                Balance:
                <strong>{{ formatCurrency(Math.max(0, confirmOrderTotal - Number(confirmPaymentAmount || 0))) }}</strong>
              </span>
            </div>
          </div>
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

        <div class="mt-2 border-t border-slate-200 pt-3">
          <div class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-500">
            Recent Stock Adjustment History
          </div>
          <div v-if="stockHistoryLoading" class="text-xs text-slate-500">Loading history...</div>
          <div v-else-if="!stockHistory.length" class="text-xs text-slate-500">
            No stock adjustments recorded yet for this part.
          </div>
          <div v-else class="max-h-44 space-y-2 overflow-y-auto pr-1">
            <div
              v-for="item in stockHistory"
              :key="item.id"
              class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="font-bold" :class="item.change > 0 ? 'text-emerald-700' : 'text-rose-700'">
                  {{ item.change > 0 ? `+${item.change}` : item.change }}
                  <span class="font-normal text-slate-600">
                    ({{ item.previous_qty }} → {{ item.new_qty }})
                  </span>
                </span>
                <span class="text-[11px] text-slate-500">
                  {{ String(item.adjusted_at || item.created_at).replace('T', ' ').slice(0, 16) }}
                </span>
              </div>
              <div class="mt-0.5 text-slate-700">{{ item.reason }}</div>
              <div v-if="item.adjusted_by_user" class="mt-0.5 text-[11px] text-slate-500">
                By {{ item.adjusted_by_user.name }}
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="stockModalRow = null">Cancel</button>
        <button type="submit" class="primary" :disabled="saving">Apply adjustment</button>
      </div>
    </form>
  </div>

  <!-- Customer Service History Modal -->
  <div v-if="historyModalCustomer" class="modal-backdrop" @click.self="historyModalCustomer = null">
    <div class="modal-card modal-wide">
      <div class="modal-head">
        <div>
          <h3>Customer Service History — {{ historyModalCustomer.full_name }}</h3>
          <small class="text-slate-500">
            {{ historyModalCustomer.phone || 'No phone' }} · {{ historyModalCustomer.email || 'No email' }}
          </small>
        </div>
        <button type="button" class="icon-btn" @click="historyModalCustomer = null">
          <X class="w-4 h-4" />
        </button>
      </div>
      <div class="modal-body">
        <div v-if="historyLoading" class="empty">Loading service history...</div>
        <template v-else>
          <div v-if="(historyModalCustomer.vehicles || []).length" class="flex flex-wrap gap-2">
            <span
              v-for="v in historyModalCustomer.vehicles"
              :key="v.id"
              class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700"
            >
              {{ v.make }} {{ v.model }} ({{ v.plate_no }})
            </span>
          </div>

          <div class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>ORDER</th>
                  <th>VEHICLE</th>
                  <th>SERVICES</th>
                  <th>MECHANIC</th>
                  <th>STATUS</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="ro in historyModalCustomer.repair_orders || []" :key="ro.id">
                  <td>
                    <b>RO-{{ String(ro.id).padStart(4, '0') }}</b>
                    <small>{{ String(ro.appointment_at || ro.created_at || '').slice(0, 10) }}</small>
                  </td>
                  <td>{{ ro.vehicle ? `${ro.vehicle.make} ${ro.vehicle.model} (${ro.vehicle.plate_no})` : '—' }}</td>
                  <td>{{ (ro.services || []).map((s) => s.name).join(', ') || 'General Service' }}</td>
                  <td>{{ ro.mechanic?.full_name || 'Unassigned' }}</td>
                  <td><span class="badge" :class="badgeClass(ro.status)">{{ ro.status }}</span></td>
                </tr>
                <tr v-if="!(historyModalCustomer.repair_orders || []).length">
                  <td colspan="5" class="empty">No repair orders recorded for this customer yet.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="historyModalCustomer = null">Close</button>
      </div>
    </div>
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
          Recorded payments cannot be deleted. Reversing a payment keeps a record of the refund and updates the invoice balance.
        </p>
        <div class="field">
          <label for="reverse-reason">Reason for Refund / Reversal</label>
          <input id="reverse-reason" v-model="reverseReason" type="text" required />
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="outline" @click="reverseModalRow = null">Cancel</button>
        <button type="submit" class="primary" :disabled="saving">Confirm Reversal</button>
      </div>
    </form>
  </div>

  <!-- Vehicle Service History Modal -->
  <div v-if="vehicleHistoryRow" class="modal-backdrop" @click.self="vehicleHistoryRow = null">
    <div class="modal-card modal-wide">
      <div class="modal-head">
        <div>
          <h3>
            Service History — {{ vehicleHistoryRow.make }} {{ vehicleHistoryRow.model }}
            ({{ vehicleHistoryRow.plate_no }})
          </h3>
          <small class="text-xs text-slate-500">
            Owner: {{ vehicleHistoryRow.customer?.full_name || '—' }} ·
            Mileage: {{ vehicleHistoryRow.mileage ?? 0 }} km
          </small>
        </div>
        <button type="button" class="icon-btn" @click="vehicleHistoryRow = null">
          <X class="w-4 h-4" />
        </button>
      </div>

      <div class="modal-body space-y-3">
        <div v-if="vehicleHistoryLoading" class="empty">Loading service history...</div>

        <template v-else-if="vehicleHistoryData">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
              <div class="text-slate-500">Total Repairs</div>
              <strong class="text-base text-slate-900">{{ vehicleHistoryStats.totalJobs }}</strong>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
              <div class="text-slate-500">Completed Jobs</div>
              <strong class="text-base text-emerald-700">{{ vehicleHistoryStats.completed }}</strong>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
              <div class="text-slate-500">Total Billed / Estimated</div>
              <strong class="text-base text-slate-900">{{ formatCurrency(vehicleHistoryStats.totalSpent) }}</strong>
            </div>
          </div>

          <div
            v-if="!vehicleHistoryData.repair_orders?.length"
            class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center text-xs text-slate-500"
          >
            No repair orders recorded for this vehicle yet.
          </div>

          <div v-else class="space-y-2.5 max-h-[52vh] overflow-y-auto pr-1">
            <div
              v-for="order in vehicleHistoryData.repair_orders"
              :key="order.id"
              class="rounded-xl border border-slate-200 bg-white p-3 text-xs space-y-2"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                  <strong class="text-sm text-slate-900">RO-{{ String(order.id).padStart(4, '0') }}</strong>
                  <span class="badge" :class="badgeClass(order.status)">{{ order.status }}</span>
                </div>
                <span class="text-slate-500">
                  {{ formatDate(order.appointment_at || order.opened_at || order.created_at) }}
                </span>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-600">
                <div>
                  <span class="text-slate-400">Mechanic:</span>
                  <strong class="text-slate-800 ml-1">{{ order.mechanic?.full_name || 'Unassigned' }}</strong>
                </div>
                <div class="sm:text-right">
                  <span class="text-slate-400">Amount:</span>
                  <strong class="text-slate-900 ml-1">
                    {{
                      formatCurrency(
                        order.invoice
                          ? order.invoice.total
                          : Number(order.labor_total || 0) + Number(order.parts_total || 0)
                      )
                    }}
                  </strong>
                  <span v-if="order.invoice" class="ml-1.5 text-[11px] font-semibold text-slate-500">
                    (INV-{{ String(order.invoice.id).padStart(4, '0') }} · {{ formatInvoiceStatus(order.invoice.status) }})
                  </span>
                </div>
              </div>

              <div v-if="order.services?.length" class="text-slate-700">
                <span class="text-slate-400">Services:</span>
                {{ order.services.map((s) => s.name).join(', ') }}
              </div>

              <div v-if="order.parts?.length" class="text-slate-700">
                <span class="text-slate-400">Parts Used:</span>
                {{ order.parts.map((p) => `${p.name} (×${p.pivot?.quantity ?? 1})`).join(', ') }}
              </div>

              <div v-if="order.diagnosis || order.notes" class="text-[11px] text-slate-500 border-t border-slate-100 pt-1.5">
                {{ order.diagnosis || order.notes }}
              </div>
            </div>
          </div>
        </template>

        <div v-else class="alert-banner">Unable to load vehicle service history.</div>
      </div>

      <div class="modal-foot">
        <button type="button" class="outline" @click="vehicleHistoryRow = null">Close</button>
      </div>
    </div>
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
        v-if="canUpdateStatusAction"
        type="button"
        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100"
        @click="handleMenuAction('status')"
      >
        <SlidersHorizontal class="w-3.5 h-3.5 text-slate-500" />
        Status
      </button>

      <button
        v-if="canEditRow()"
        type="button"
        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100"
        @click="handleMenuAction('edit')"
      >
        <Pencil class="w-3.5 h-3.5 text-slate-500" />
        Edit
      </button>

      <button
        v-if="canDeleteRow(openMenuRow)"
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
