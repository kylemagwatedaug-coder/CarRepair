<script setup>
import { onMounted, reactive, ref } from 'vue'
import { Settings, ShieldCheck, Save } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'

const loading = ref(true)
const saving = ref(false)
const error = ref('')
const notice = ref('')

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
})

async function loadSettings() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/settings')
    Object.assign(form, data.data || {})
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
    Object.assign(form, data.data || {})
    notice.value = data.message || 'System settings saved.'
  } catch (err) {
    error.value = formatApiError(err, 'Unable to save system settings.')
  } finally {
    saving.value = false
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

        <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3.5 cursor-pointer">
          <input v-model="form.allow_staff_payments" type="checkbox" class="mt-0.5" />
          <div>
            <strong class="block text-xs text-slate-900">Authorize Staff / Receptionist Payment Processing</strong>
            <small class="text-slate-600">
              Allows staff/receptionists to create invoices and record customer payments. Admins and Cashiers always retain billing access.
            </small>
          </div>
        </label>

        <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3.5 cursor-pointer">
          <input v-model="form.allow_staff_inventory" type="checkbox" class="mt-0.5" />
          <div>
            <strong class="block text-xs text-slate-900">Authorize Staff / Receptionist Inventory Modifications</strong>
            <small class="text-slate-600">
              Disabled by default. When enabled, staff/receptionists may manage spare parts, stock adjustments, and suppliers.
            </small>
          </div>
        </label>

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
</template>
