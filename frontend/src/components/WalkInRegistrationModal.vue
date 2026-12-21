<script setup>
import { computed, onMounted, ref } from 'vue'
import { X, UserPlus } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency } from '@/config/modules'

const emit = defineEmits(['close', 'created'])
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const customers = ref([])
const vehicles = ref([])
const services = ref([])
const mechanics = ref([])
const customerSearch = ref('')
const selectedCustomerId = ref('')
const selectedVehicleId = ref('')
const selectedServices = ref([])
const form = ref({ full_name: '', phone: '', email: '', plate_no: '', make: '', model: '', vehicle_type: '', mileage: '', problem: '', inspection: '', mechanic_id: '', completion: '' })
const matches = computed(() => customers.value.filter(c => `${c.full_name} ${c.phone || ''} ${c.email || ''}`.toLowerCase().includes(customerSearch.value.toLowerCase())).slice(0, 8))
const estimate = computed(() => services.value.filter(s => selectedServices.value.includes(s.id)).reduce((sum, s) => sum + Number(s.base_price || 0), 0))
async function load() {
  try {
    const [c, s, e] = await Promise.all([api.get('/customers', { params: { per_page: 200 } }), api.get('/services', { params: { per_page: 200 } }), api.get('/employees', { params: { per_page: 200 } })])
    customers.value = c.data.data || []
    services.value = (s.data.data || []).filter(x => x.is_active)
    mechanics.value = (e.data.data || []).filter(x => x.status === 'Active' && /mechanic/i.test(x.position || ''))
  } catch (err) { error.value = formatApiError(err, 'Unable to load registration options.') }
  finally { loading.value = false }
}
async function chooseCustomer(c) {
  selectedCustomerId.value = String(c.id)
  customerSearch.value = c.full_name
  Object.assign(form.value, { full_name: c.full_name, phone: c.phone || '', email: c.email || '' })
  selectedVehicleId.value = ''
  try { const r = await api.get('/vehicles', { params: { customer_id: c.id, per_page: 200 } }); vehicles.value = (r.data.data || []).filter(v => v.customer_id === c.id) }
  catch { vehicles.value = [] }
}
async function submit() {
  saving.value = true; error.value = ''
  try {
    const payload = {
      request_key: crypto.randomUUID(),
      customer_id: selectedCustomerId.value ? Number(selectedCustomerId.value) : undefined,
      customer: selectedCustomerId.value ? undefined : { full_name: form.value.full_name, phone: form.value.phone || null, email: form.value.email || null },
      vehicle_id: selectedVehicleId.value ? Number(selectedVehicleId.value) : undefined,
      vehicle: selectedVehicleId.value ? undefined : { plate_no: form.value.plate_no, make: form.value.make, model: form.value.model, vehicle_type: form.value.vehicle_type || null, mileage: Number(form.value.mileage || 0) },
      reported_problem: form.value.problem, inspection: form.value.inspection || null,
      service_ids: selectedServices.value, mechanic_id: form.value.mechanic_id ? Number(form.value.mechanic_id) : null,
      estimated_completion_at: form.value.completion || null,
    }
    const { data } = await api.post('/repair-orders/walk-in', payload)
    emit('created', data.data); emit('close')
  } catch (err) { error.value = formatApiError(err, 'Could not register walk-in customer.') }
  finally { saving.value = false }
}
onMounted(load)
</script>

<template>
  <div class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 p-3 sm:p-5" @click.self="emit('close')">
    <section class="flex max-h-[min(92dvh,900px)] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
      <header class="mb-3 flex shrink-0 items-start justify-between border-b border-slate-100 bg-white pb-3"><div><small class="font-bold tracking-widest text-emerald-700">REPAIR ORDER · WALK-IN</small><h2 class="mt-1 text-xl font-bold text-slate-900">Register Walk-in Customer</h2><p class="text-sm text-slate-500">Register the visit and create its repair order together.</p></div><button class="rounded-lg p-2 hover:bg-slate-100" @click="emit('close')"><X class="h-5 w-5" /></button></header>
      <p v-if="error" class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
      <p v-if="loading" class="py-8 text-center text-slate-500">Loading customers and services…</p>
      <form v-else class="flex min-h-0 flex-1 flex-col overflow-hidden" @submit.prevent="submit">
        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain py-1 pr-1">
        <div class="rounded-xl border border-slate-200 p-4"><h3 class="mb-3 font-semibold">Customer</h3><label class="mb-1 block text-xs font-semibold text-slate-600">Search existing customer</label><input v-model="customerSearch" class="h-10 w-full rounded-lg border border-slate-300 px-3 text-sm" placeholder="Name, phone, or email" @input="selectedCustomerId = ''; selectedVehicleId = ''" /><div v-if="customerSearch && !selectedCustomerId" class="mt-1 max-h-32 overflow-auto rounded border bg-white"> <button v-for="c in matches" :key="c.id" type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-slate-50" @click="chooseCustomer(c)">{{ c.full_name }} · {{ c.phone || c.email || 'No contact' }}</button></div>
          <div v-if="!selectedCustomerId" class="mt-3 grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3"><input v-model="form.full_name" required placeholder="Customer name" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /><input v-model="form.phone" placeholder="Contact number" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /><input v-model="form.email" type="email" placeholder="Email (optional)" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /></div>
        </div>
        <div class="rounded-xl border border-slate-200 p-4"><h3 class="mb-3 font-semibold">Vehicle</h3><select v-if="vehicles.length" v-model="selectedVehicleId" class="mb-3 h-10 w-full rounded-lg border px-3 text-sm"><option value="">Add another vehicle</option><option v-for="v in vehicles" :key="v.id" :value="String(v.id)">{{ v.plate_no }} · {{ v.make }} {{ v.model }}</option></select><div v-if="!selectedVehicleId" class="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3"><input v-model="form.plate_no" required placeholder="Plate number" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /><input v-model="form.make" required placeholder="Brand / make" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /><input v-model="form.model" required placeholder="Model" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /><input v-model="form.vehicle_type" placeholder="Vehicle type" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /><input v-model.number="form.mileage" type="number" min="0" placeholder="Mileage (km)" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" /></div></div>
        <div class="rounded-xl border border-slate-200 p-4"><h3 class="mb-3 font-semibold">Inspection and repair</h3><label class="mb-1 block text-xs font-semibold text-slate-600">Reported problem</label><textarea v-model="form.problem" required rows="2" class="w-full rounded-lg border border-slate-300 p-3 text-sm" placeholder="What needs attention?" /><label class="mb-1 mt-3 block text-xs font-semibold text-slate-600">Initial inspection</label><textarea v-model="form.inspection" rows="2" class="w-full rounded-lg border border-slate-300 p-3 text-sm" placeholder="Condition and inspection notes" /><div class="mt-3 grid gap-3 sm:grid-cols-2"><select v-model="form.mechanic_id" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm"><option value="">Assign mechanic later</option><option v-for="m in mechanics" :key="m.id" :value="m.id">{{ m.full_name }}</option></select><input v-model="form.completion" type="datetime-local" class="h-10 min-w-0 rounded-lg border border-slate-300 px-3 text-sm" aria-label="Estimated completion" /></div><div class="mt-4"><p class="mb-2 text-sm font-semibold">Requested services</p><label v-for="s in services" :key="s.id" class="flex items-center justify-between border-t py-2 text-sm"><span><input v-model="selectedServices" type="checkbox" :value="s.id" class="mr-2" />{{ s.name }}</span><span>{{ formatCurrency(Number(s.base_price || 0)) }}</span></label></div><p class="mt-2 text-right font-bold">Estimated labor: {{ formatCurrency(estimate) }}</p></div>
        </div>
        <div class="flex shrink-0 justify-end gap-2 border-t border-slate-100 bg-white pt-3"><button type="button" class="rounded-lg border px-4 py-2 text-sm" @click="emit('close')">Cancel</button><button :disabled="saving || selectedServices.length === 0" class="flex items-center gap-2 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"><UserPlus class="h-4 w-4" />{{ saving ? 'Saving…' : 'Create Walk-in Repair Order' }}</button></div>
      </form>
    </section>
  </div>
</template>
