<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Settings, ShieldCheck, Save } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { notify } from '@/services/toast'

const router = useRouter()
const auth = useAuthStore()

const loading = ref(true)
const saving = ref(false)
const error = ref('')
const notice = ref('')
const auditLogs = ref([])
const backupBusy = ref(false)
const restoreFile = ref(null)
const restorePhrase = ref('')
const restoreConfirmOpen = ref(false)
const permissionRoles = [
  { value: 'manager', label: 'Manager' },
  { value: 'service_advisor', label: 'Service Advisor' },
  { value: 'cashier', label: 'Cashier' },
  { value: 'mechanic', label: 'Mechanic' },
  { value: 'staff', label: 'Staff' },
]
const permissionFields = [
  { key: 'can_manage_users', label: 'Manage users and employees' },
  { key: 'can_manage_settings', label: 'Change workshop settings' },
  { key: 'can_manage_services', label: 'Manage service catalog' },
  { key: 'can_view_customers', label: 'View customers and vehicles' },
  { key: 'can_manage_customers', label: 'Manage customers and vehicles' },
  { key: 'can_manage_repairs', label: 'Manage repair orders' },
  { key: 'can_approve_parts_requests', label: 'Approve parts requests' },
  { key: 'can_view_repair_reports', label: 'View repair reports' },
  { key: 'can_view_inventory', label: 'View shop parts and stock' },
  { key: 'can_manage_inventory', label: 'Manage parts and suppliers' },
  { key: 'can_view_inventory_reports', label: 'View inventory reports' },
  { key: 'can_process_payments', label: 'Invoices and payments' },
  { key: 'can_view_financial_reports', label: 'Financial reports' },
]

const permissionDefaults = {
  manager: Object.fromEntries(permissionFields.map(({ key }) => [key, true])),
  service_advisor: { can_manage_users: false, can_manage_settings: false, can_manage_services: false, can_view_customers: true, can_manage_customers: true, can_manage_repairs: true, can_approve_parts_requests: true, can_view_repair_reports: true, can_view_inventory: true, can_manage_inventory: false, can_view_inventory_reports: true, can_process_payments: true, can_view_financial_reports: false },
  cashier: { can_manage_users: false, can_manage_settings: false, can_manage_services: false, can_view_customers: true, can_manage_customers: false, can_manage_repairs: false, can_approve_parts_requests: false, can_view_repair_reports: true, can_view_inventory: true, can_manage_inventory: false, can_view_inventory_reports: true, can_process_payments: true, can_view_financial_reports: true },
  mechanic: { can_manage_users: false, can_manage_settings: false, can_manage_services: false, can_view_customers: false, can_manage_customers: false, can_manage_repairs: true, can_approve_parts_requests: false, can_view_repair_reports: true, can_view_inventory: true, can_manage_inventory: false, can_view_inventory_reports: true, can_process_payments: false, can_view_financial_reports: false },
  staff: { can_manage_users: false, can_manage_settings: false, can_manage_services: false, can_view_customers: true, can_manage_customers: true, can_manage_repairs: true, can_approve_parts_requests: true, can_view_repair_reports: true, can_view_inventory: true, can_manage_inventory: false, can_view_inventory_reports: true, can_process_payments: true, can_view_financial_reports: false },
}

const form = reactive({
  workshop_name: 'Pitstop Auto Hub',
  business_hours: 'Mon–Sat · 8:00 AM – 5:30 PM',
  contact_phone: '',
  contact_email: '',
  address: '',
  bay_slot_capacity: 2,
  downpayment_percent: 50,
  default_tax_rate: 12,
  allow_staff_payments: true,
  allow_staff_inventory: false,
  role_permissions: structuredClone(permissionDefaults),
})

function applySettings(data = {}) {
  Object.assign(form, data)
  const saved = data.role_permissions || {}
  const defaults = structuredClone(permissionDefaults)
  for (const role of ['service_advisor', 'staff']) {
    defaults[role].can_manage_inventory = Boolean(form.allow_staff_inventory)
    defaults[role].can_process_payments = Boolean(form.allow_staff_payments)
  }
  form.role_permissions = Object.fromEntries(permissionRoles.map(({ value }) => [
    value,
    { ...defaults[value], ...(saved[value] || {}) },
  ]))
}

async function loadSettings() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/settings')
    applySettings(data.data || {})
    if (['admin', 'manager'].includes(auth.user?.role)) {
      const audit = await api.get('/audit-logs', { params: { per_page: 20 } })
      auditLogs.value = audit.data.data || []
    } else {
      auditLogs.value = []
    }
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load system settings.')
  } finally {
    loading.value = false
  }
}

async function saveSettings() {
  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    const { data } = await api.put('/settings', { ...form })
    applySettings(data.data || {})
    await auth.fetchMe()
    notice.value = data.message || 'System settings saved.'
  } catch (err) {
    error.value = formatApiError(err, 'Unable to save system settings.')
    notify(error.value, 'error')
  } finally {
    saving.value = false
  }
}

async function downloadBackup() {
  backupBusy.value = true
  error.value = ''
  try {
    const response = await api.get('/backups/download', { responseType: 'blob' })
    const url = URL.createObjectURL(response.data)
    const link = document.createElement('a')
    link.href = url
    link.download = `carrepair-backup-${new Date().toISOString().replace(/[:.]/g, '-')}.json`
    link.click()
    URL.revokeObjectURL(url)
    notice.value = 'Database backup downloaded. Store it securely.'
    notify(notice.value, 'success')
  } catch (err) {
    error.value = formatApiError(err, 'Unable to download database backup.')
    notify(error.value, 'error')
  } finally {
    backupBusy.value = false
  }
}

async function restoreBackup() {
  if (!restoreFile.value || restorePhrase.value !== 'RESTORE') return
  restoreConfirmOpen.value = true
}

async function confirmRestoreBackup() {
  if (!restoreFile.value || restorePhrase.value !== 'RESTORE') return
  backupBusy.value = true
  error.value = ''
  try {
    const body = new FormData()
    body.append('backup_file', restoreFile.value)
    body.append('confirmation', restorePhrase.value)
    const { data } = await api.post('/backups/restore', body, { headers: { 'Content-Type': 'multipart/form-data' } })
    notice.value = data.message || 'Backup restored.'
    notify(notice.value, 'success')
    restoreConfirmOpen.value = false
    auth.clearSession()
    await router.replace('/login')
  } catch (err) {
    error.value = formatApiError(err, 'Unable to restore backup.')
    notify(error.value, 'error')
  } finally {
    backupBusy.value = false
  }
}

onMounted(loadSettings)
</script>

<template>
  <div class="module-intro">
    <div>
      <small>PITSTOP AUTO HUB · ADMINISTRATOR ONLY</small>
      <h2>System Settings &amp; Role Authorizations</h2>
      <p>Configure workshop details, booking parameters, and staff permission policies.</p>
    </div>
  </div>

  <div v-if="error" class="alert-banner">{{ error }}</div>
  <div v-if="notice" class="success-banner mb-4">{{ notice }}</div>
  <ConfirmDialog
    :open="restoreConfirmOpen"
    title="Restore this database backup?"
    message="The selected backup replaces the current workshop records and signs all users out."
    detail="You already entered RESTORE. Make sure this is the backup you intend to apply."
    confirm-label="Restore backup"
    danger
    :busy="backupBusy"
    @cancel="restoreConfirmOpen = false"
    @confirm="confirmRestoreBackup"
  />

  <form v-if="!loading" class="grid grid-cols-1 lg:grid-cols-2 gap-4" @submit.prevent="saveSettings">
    <article class="panel p-5 space-y-3">
      <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
        <Settings class="w-4 h-4 text-[#ef633b]" />
        <h3 class="m-0 text-sm font-extrabold">Workshop Profile &amp; Operations</h3>
      </div>

      <div class="field">
        <label for="set-name">Workshop Name</label>
        <input id="set-name" v-model="form.workshop_name" type="text" required />
      </div>

      <div class="field">
        <label for="set-hours">Business Hours</label>
        <input id="set-hours" v-model="form.business_hours" type="text" required />
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="field">
          <label for="set-phone">Contact Phone</label>
          <input id="set-phone" v-model="form.contact_phone" type="text" />
        </div>
        <div class="field">
          <label for="set-email">Contact Email</label>
          <input id="set-email" v-model="form.contact_email" type="email" />
        </div>
      </div>

      <div class="field">
        <label for="set-address">Workshop Address</label>
        <input id="set-address" v-model="form.address" type="text" />
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div class="field">
          <label for="set-bays">Bay Capacity</label>
          <input id="set-bays" v-model.number="form.bay_slot_capacity" type="number" min="1" max="20" required />
        </div>
        <div class="field">
          <label for="set-dp">Downpayment (%)</label>
          <input id="set-dp" v-model.number="form.downpayment_percent" type="number" min="10" max="100" required />
        </div>
        <div class="field">
          <label for="set-tax">Default VAT (%)</label>
          <input id="set-tax" v-model.number="form.default_tax_rate" type="number" step="0.5" min="0" max="50" required />
        </div>
      </div>
    </article>

    <article class="panel p-5 flex flex-col justify-between gap-4">
      <div class="space-y-4">
        <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
          <ShieldCheck class="w-4 h-4 text-emerald-600" />
          <h3 class="m-0 text-sm font-extrabold">Role Security &amp; Staff Permissions</h3>
        </div>

        <div class="table-scroll rounded-xl border border-slate-200">
          <table class="min-w-[760px]">
            <thead><tr><th>PERMISSION</th><th v-for="role in permissionRoles" :key="role.value">{{ role.label }}</th></tr></thead>
            <tbody>
              <tr v-for="permission in permissionFields" :key="permission.key">
                <td class="font-semibold">{{ permission.label }}</td>
                <td v-for="role in permissionRoles" :key="role.value" class="text-center">
                  <input v-model="form.role_permissions[role.value][permission.key]" type="checkbox" :aria-label="`${role.label}: ${permission.label}`" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <small class="text-slate-500">Admin permissions are always enabled. Changes take effect on the next API request.</small>

        <div class="rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-600">
          <strong class="text-slate-800">Enforced Role Boundaries:</strong>
          Mechanics are always restricted to their own assigned repair orders and never have access to user accounts, financial reports, customer payment records, or system settings.
        </div>
      </div>

      <div class="flex justify-end">
        <button type="submit" class="primary" :disabled="saving">
          <Save class="w-4 h-4" /> {{ saving ? 'Saving Settings...' : 'Save System Settings' }}
        </button>
      </div>
    </article>
  </form>
  <div v-else class="panel empty">Loading system settings...</div>

  <article v-if="!loading && ['admin', 'manager'].includes(auth.user?.role)" class="panel p-5 mt-4">
    <div class="panel-head">
      <div><small>ADMIN &amp; MANAGER ONLY</small><h3>Recent Audit Activity</h3></div>
      <span class="text-xs text-slate-500">Latest {{ auditLogs.length }} changes</span>
    </div>
    <div class="table-scroll">
      <table>
        <thead><tr><th>WHEN</th><th>USER</th><th>ACTION</th><th>RECORD</th><th>CHANGED FIELDS</th></tr></thead>
        <tbody>
          <tr v-for="entry in auditLogs" :key="entry.id">
            <td>{{ new Date(entry.created_at).toLocaleString() }}</td>
            <td>{{ entry.user?.name || 'Former user' }}</td>
            <td>{{ entry.action }}</td>
            <td>{{ entry.subject_type || '—' }} {{ entry.subject_id }}</td>
            <td>{{ entry.details?.changed_fields?.join(', ') || '—' }}</td>
          </tr>
          <tr v-if="!auditLogs.length"><td colspan="5" class="empty">No recorded changes yet.</td></tr>
        </tbody>
      </table>
    </div>
  </article>

  <article v-if="!loading && auth.user?.role === 'admin'" class="panel p-5 mt-4 space-y-4">
    <div>
      <small>ADMIN ONLY</small>
      <h3 class="mt-1">Database Backup &amp; Restore</h3>
      <p class="text-sm text-slate-600">Backups contain customer, vehicle, repair, inventory, invoice, payment, and user records. Keep downloaded files private.</p>
    </div>
    <div class="flex flex-wrap gap-3 items-center">
      <button type="button" class="outline" :disabled="backupBusy" @click="downloadBackup">
        {{ backupBusy ? 'Working...' : 'Download Backup' }}
      </button>
      <input type="file" accept=".json,application/json" @change="restoreFile = $event.target.files?.[0] || null" />
      <input v-model="restorePhrase" class="outline max-w-40" placeholder="Type RESTORE" aria-label="Restore confirmation" />
      <button type="button" class="danger" :disabled="backupBusy || !restoreFile || restorePhrase !== 'RESTORE'" @click="restoreBackup">
        Restore Selected Backup
      </button>
    </div>
    <small class="text-rose-700">Restore replaces current application records, revokes current sign-in tokens, and signs everyone out.</small>
  </article>
</template>
