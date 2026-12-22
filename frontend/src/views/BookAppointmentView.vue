<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  Wrench,
  Calendar,
  ArrowRight,
  ArrowLeft,
  User,
  CarFront,
  Cog,
  Droplets,
  Disc,
  CircleDot,
  BatteryCharging,
  Clock,
  Headphones,
  X,
  CheckCircle2,
  Search,
  Images,
  Check,
  CreditCard,
  QrCode,
  ShieldCheck,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency } from '@/config/modules'
import { vehicleMakes, vehicleModelsByMake } from '@/config/vehicleCatalog'
import { getEmailSuggestion } from '@/utils/emailSuggestion'
import PitstopLogo from '@/components/PitstopLogo.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { notify } from '@/services/toast'

const today = new Date().toISOString().slice(0, 10)

// Auto-load all workshop photos dropped into frontend/src/assets/services/<service-slug>/
const servicePhotoModules = import.meta.glob(
  '@/assets/services/**/*.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}',
  { eager: true, import: 'default' }
)

const services = ref([])
const servicesLoading = ref(true)
const mechanics = ref([])
const slots = ref([])
const slotsLoading = ref(false)
const submitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})
const confirmation = ref(null)

// Book Now modal wizard: 1 = choose service, 2 = customer & schedule form, 3 = confirmed
const bookModalOpen = ref(false)
const modalStep = ref(1)

// Explore Services gallery modal
const exploreModalOpen = ref(false)
const exploreService = ref(null)
const lightboxPhoto = ref(null)

// My Appointments lookup modal
const myAppointmentsOpen = ref(false)
const lookupPlate = ref('')
const lookupContact = ref('')
const lookupLoading = ref(false)
const lookupError = ref('')
const lookupResults = ref([])
const lookupSearched = ref(false)
const lookupNotice = ref('')
const lookupActionLoading = ref(false)
const cancelTarget = ref(null)
const rescheduleRow = ref(null)
const rescheduleDate = ref(today)
const rescheduleSlot = ref('')
const rescheduleSlots = ref([])
const rescheduleSlotsLoading = ref(false)

const selectedModelOption = ref('')
const customVehicleModel = ref('')

const form = reactive({
  service_ids: [],
  full_name: '',
  phone: '',
  email: '',
  vehicle_make: '',
  vehicle_model: '',
  plate_no: '',
  preferred_date: today,
  time_slot: '',
  mechanic_id: '',
  notes: '',
  payment_option: 'downpayment',
  payment_channel: 'card',
  cardholder_name: '',
  card_number: '',
  card_expiry: '',
  card_cvv: '',
  qr_wallet: 'GCash',
  qr_reference_no: '',
})

const availableModels = computed(() => vehicleModelsByMake[form.vehicle_make] || [])

const selectedServices = computed(() =>
  services.value.filter((s) => form.service_ids.includes(s.id))
)

const availableMechanics = computed(() => mechanics.value.filter((m) => m.available))
const unavailableMechanics = computed(() => mechanics.value.filter((m) => !m.available))
const selectedMechanic = computed(() =>
  mechanics.value.find((m) => String(m.id) === String(form.mechanic_id)) || null
)

const customerEmailSuggestion = computed(() => getEmailSuggestion(form.email))

const totalEstimate = computed(() =>
  selectedServices.value.reduce((sum, s) => sum + Number(s.base_price || 0), 0)
)

const downpaymentAmount = computed(() => Number((totalEstimate.value * 0.5).toFixed(2)))

const payableNow = computed(() =>
  form.payment_option === 'full' ? Number(totalEstimate.value.toFixed(2)) : downpaymentAmount.value
)

const remainingBalanceAfterPay = computed(() =>
  Math.max(0, Number((totalEstimate.value - payableNow.value).toFixed(2)))
)

const detectedCardBrand = computed(() => {
  const digits = (form.card_number || '').replace(/\D+/g, '')
  if (!digits) return ''
  if (digits.startsWith('4')) return 'VISA'
  if (/^(5[1-5]|2[2-7])/.test(digits)) return 'Mastercard'
  if (/^3[47]/.test(digits)) return 'AMEX'
  return 'Card'
})

function onCardNumberInput(event) {
  const digits = event.target.value.replace(/\D+/g, '').slice(0, 19)
  form.card_number = digits.replace(/(\d{4})(?=\d)/g, '$1 ')
}

function onCardExpiryInput(event) {
  const digits = event.target.value.replace(/\D+/g, '').slice(0, 4)
  if (digits.length >= 3) {
    form.card_expiry = `${digits.slice(0, 2)}/${digits.slice(2)}`
  } else {
    form.card_expiry = digits
  }
}

function onCardCvvInput(event) {
  form.card_cvv = event.target.value.replace(/\D+/g, '').slice(0, 4)
}

const qrModules = computed(() => {
  const size = 21
  const seedText = `PITSTOP|${form.qr_wallet}|${payableNow.value.toFixed(2)}|${form.plate_no || 'BOOKING'}`
  let hash = 2166136261
  for (let i = 0; i < seedText.length; i += 1) {
    hash ^= seedText.charCodeAt(i)
    hash = Math.imul(hash, 16777619)
  }

  const isFinder = (r, c, top, left) => {
    const dr = r - top
    const dc = c - left
    if (dr < 0 || dr > 6 || dc < 0 || dc > 6) return null
    if (dr === 0 || dr === 6 || dc === 0 || dc === 6) return true
    if (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4) return true
    return false
  }

  const cells = []
  let state = hash >>> 0
  for (let r = 0; r < size; r += 1) {
    for (let c = 0; c < size; c += 1) {
      const f1 = isFinder(r, c, 0, 0)
      const f2 = isFinder(r, c, 0, size - 7)
      const f3 = isFinder(r, c, size - 7, 0)
      const inSeparator =
        (r === 7 && (c <= 7 || c >= size - 8)) ||
        (c === 7 && (r <= 7 || r >= size - 8)) ||
        (r === size - 8 && c <= 7) ||
        (c === size - 8 && r <= 7)

      let dark = false
      if (f1 !== null) dark = f1
      else if (f2 !== null) dark = f2
      else if (f3 !== null) dark = f3
      else if (inSeparator) dark = false
      else if (r === 6 || c === 6) dark = (r + c) % 2 === 0
      else {
        state = (Math.imul(state, 1664525) + 1013904223) >>> 0
        dark = (state & 3) !== 0 && ((state >>> 4) & 1) === 1
      }

      if (dark) {
        cells.push({ key: `${r}-${c}`, x: c, y: r })
      }
    }
  }
  return cells
})

function proceedToPaymentStep() {
  submitError.value = ''
  fieldErrors.value = {}
  if (!form.service_ids.length) {
    submitError.value = 'Please select at least one service.'
    return
  }
  if (!form.cardholder_name.trim() && form.full_name.trim()) {
    form.cardholder_name = form.full_name.trim()
  }
  modalStep.value = 3
}

function serviceSlug(name = '') {
  return name
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')
}

function formatPhotoCaption(filename, index) {
  const base = filename
    .replace(/\.[^.]+$/, '')
    .replace(/^\d+[-_\s]*/, '')
    .replace(/[-_]+/g, ' ')
    .trim()
  if (!base || /^(img|dsc|pxl|photo|image)/i.test(base)) {
    return `Step ${index + 1}`
  }
  return base.replace(/\b\w/g, (c) => c.toUpperCase())
}

function photosForService(serviceName = '') {
  const slug = serviceSlug(serviceName)
  if (!slug) return []
  const marker = `/assets/services/${slug}/`

  return Object.entries(servicePhotoModules)
    .filter(([path]) => path.replace(/\\/g, '/').includes(marker))
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([path, src], idx) => {
      const filename = path.split(/[/\\]/).pop() || `photo-${idx + 1}`
      return {
        src,
        filename,
        caption: formatPhotoCaption(filename, idx),
      }
    })
}

function serviceIcon(name = '') {
  const lower = name.toLowerCase()
  if (lower.includes('engine')) return Cog
  if (lower.includes('oil')) return Droplets
  if (lower.includes('brake')) return Disc
  if (lower.includes('tire') || lower.includes('wheel')) return CircleDot
  if (lower.includes('electrical') || lower.includes('battery')) return BatteryCharging
  return Wrench
}

function formatSlotTime(iso) {
  if (!iso) return '—'
  const date = new Date(iso)
  return date.toLocaleString('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

function bayLabel(slot) {
  const open = slot.capacity - slot.booked
  if (!slot.available || open <= 0) return 'Full'
  return open === 1 ? '1 bay open' : `${open} bays open`
}

function scrollToSection(id) {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' })
}

function openBookModal(preselectedServiceId = null) {
  confirmation.value = null
  submitError.value = ''
  fieldErrors.value = {}
  if (preselectedServiceId) {
    form.service_ids = [preselectedServiceId]
    modalStep.value = 2
    loadSlots()
  } else {
    modalStep.value = 1
  }
  bookModalOpen.value = true
  if (!services.value.length) {
    loadServices()
  }
}

function openExploreModal() {
  exploreService.value = null
  lightboxPhoto.value = null
  exploreModalOpen.value = true
  if (!services.value.length) {
    loadServices()
  }
}

function bookFromExplore(svc) {
  exploreModalOpen.value = false
  openBookModal(svc.id)
}

function chooseService(svc) {
  if (!form.service_ids.includes(svc.id)) {
    form.service_ids = [svc.id]
  }
  submitError.value = ''
  fieldErrors.value = {}
  modalStep.value = 2
  loadSlots()
}

function toggleServiceInForm(svc) {
  if (form.service_ids.includes(svc.id)) {
    if (form.service_ids.length > 1) {
      form.service_ids = form.service_ids.filter((id) => id !== svc.id)
    }
  } else {
    form.service_ids = [...form.service_ids, svc.id]
  }
}

async function loadServices() {
  servicesLoading.value = true
  try {
    const { data } = await api.get('/public/services')
    services.value = data.data || []
  } catch {
    services.value = []
  } finally {
    servicesLoading.value = false
  }
}

async function loadMechanics() {
  try {
    const params = {}
    if (form.preferred_date) params.date = form.preferred_date
    if (form.time_slot) params.time_slot = form.time_slot
    const { data } = await api.get('/public/mechanics', { params })
    mechanics.value = data.data || []
    if (form.mechanic_id) {
      const selected = mechanics.value.find((m) => String(m.id) === String(form.mechanic_id))
      if (!selected || !selected.available) {
        form.mechanic_id = ''
      }
    }
  } catch {
    mechanics.value = []
  }
}

async function loadSlots() {
  if (!form.preferred_date) return
  slotsLoading.value = true
  try {
    const { data } = await api.get('/public/appointments/slots', {
      params: { date: form.preferred_date },
    })
    slots.value = data.data || []
    const stillValid = slots.value.some((s) => s.value === form.time_slot && s.available)
    if (!stillValid) {
      const firstOpen = slots.value.find((s) => s.available)
      form.time_slot = firstOpen ? firstOpen.value : ''
    }
  } catch {
    slots.value = []
  } finally {
    slotsLoading.value = false
  }
}

async function submitAppointment() {
  submitError.value = ''
  fieldErrors.value = {}
  submitting.value = true
  try {
    const payload = {
      service_ids: form.service_ids,
      full_name: form.full_name,
      phone: form.phone.trim(),
      email: form.email,
      vehicle_make: form.vehicle_make,
      vehicle_model: form.vehicle_model,
      plate_no: form.plate_no,
      preferred_date: form.preferred_date,
      time_slot: form.time_slot,
      mechanic_id: form.mechanic_id ? Number(form.mechanic_id) : null,
      notes: form.notes.trim() || null,
      payment_option: form.payment_option,
      payment_channel: form.payment_channel,
    }

    if (form.payment_channel === 'card') {
      payload.cardholder_name = form.cardholder_name.trim()
      payload.card_number = form.card_number.trim()
      payload.card_expiry = form.card_expiry.trim()
      payload.card_cvv = form.card_cvv.trim()
    } else {
      payload.qr_wallet = form.qr_wallet
      payload.qr_reference_no = form.qr_reference_no.trim()
    }

    const { data } = await api.post('/public/appointments', payload)
    confirmation.value = data.data
    form.card_number = ''
    form.card_expiry = ''
    form.card_cvv = ''
    form.qr_reference_no = ''
    modalStep.value = 4
    lookupPlate.value = data.data.vehicle?.plate_no || form.plate_no
    lookupContact.value = form.email.trim()
    await loadSlots()
  } catch (err) {
    submitError.value = formatApiError(err, 'Unable to confirm appointment. Please check your entries.')
    const errs = err?.response?.data?.errors || {}
    fieldErrors.value = errs
    const step2Keys = [
      'service_ids',
      'service_id',
      'full_name',
      'email',
      'phone',
      'vehicle_make',
      'vehicle_model',
      'plate_no',
      'preferred_date',
      'time_slot',
      'mechanic_id',
      'notes',
    ]
    if (step2Keys.some((k) => Boolean(errs[k]))) {
      modalStep.value = 2
    }
  } finally {
    submitting.value = false
  }
}

function resetBooking() {
  confirmation.value = null
  submitError.value = ''
  fieldErrors.value = {}
  form.notes = ''
  form.payment_option = 'downpayment'
  form.payment_channel = 'card'
  form.card_number = ''
  form.card_expiry = ''
  form.card_cvv = ''
  form.qr_reference_no = ''
  modalStep.value = 1
  loadSlots()
}

async function searchAppointments() {
  lookupError.value = ''
  lookupNotice.value = ''
  lookupLoading.value = true
  lookupSearched.value = true
  try {
    const { data } = await api.get('/public/appointments', {
      params: {
        plate_no: lookupPlate.value.trim(),
        ...(lookupContact.value.trim().includes('@')
          ? { email: lookupContact.value.trim() }
          : { phone: lookupContact.value.trim() }),
      },
    })
    lookupResults.value = data.data || []
  } catch (err) {
    lookupError.value = formatApiError(err, 'Unable to look up appointments.')
    lookupResults.value = []
  } finally {
    lookupLoading.value = false
  }
}

async function loadRescheduleSlots() {
  if (!rescheduleDate.value) return
  rescheduleSlotsLoading.value = true
  try {
    const { data } = await api.get('/public/appointments/slots', {
      params: { date: rescheduleDate.value },
    })
    rescheduleSlots.value = data.data || []
    const stillValid = rescheduleSlots.value.some((s) => s.value === rescheduleSlot.value && s.available)
    if (!stillValid) {
      const firstOpen = rescheduleSlots.value.find((s) => s.available)
      rescheduleSlot.value = firstOpen ? firstOpen.value : ''
    }
  } catch {
    rescheduleSlots.value = []
  } finally {
    rescheduleSlotsLoading.value = false
  }
}

function openReschedule(item) {
  rescheduleRow.value = item
  rescheduleDate.value = item.appointment_at ? String(item.appointment_at).slice(0, 10) : today
  rescheduleSlot.value = ''
  lookupError.value = ''
  lookupNotice.value = ''
  loadRescheduleSlots()
}

async function submitReschedule() {
  if (!rescheduleRow.value) return
  lookupActionLoading.value = true
  lookupError.value = ''
  lookupNotice.value = ''
  try {
    const { data } = await api.patch(`/public/appointments/${rescheduleRow.value.id}/reschedule`, {
      plate_no: lookupPlate.value.trim(),
      ...(lookupContact.value.trim().includes('@')
        ? { email: lookupContact.value.trim() }
        : { phone: lookupContact.value.trim() }),
      preferred_date: rescheduleDate.value,
      time_slot: rescheduleSlot.value,
    })
    lookupResults.value = lookupResults.value.map((r) =>
      r.id === rescheduleRow.value.id ? data.data : r
    )
    lookupNotice.value = `${rescheduleRow.value.reference} rescheduled successfully.`
    rescheduleRow.value = null
    await loadSlots()
  } catch (err) {
    lookupError.value = formatApiError(err, 'Unable to reschedule appointment.')
  } finally {
    lookupActionLoading.value = false
  }
}

async function cancelAppointment(item) {
  cancelTarget.value = item
}

async function confirmCancelAppointment() {
  const item = cancelTarget.value
  if (!item) return
  lookupActionLoading.value = true
  lookupError.value = ''
  lookupNotice.value = ''
  try {
    const { data } = await api.post(`/public/appointments/${item.id}/cancel`, {
      plate_no: lookupPlate.value.trim(),
      ...(lookupContact.value.trim().includes('@')
        ? { email: lookupContact.value.trim() }
        : { phone: lookupContact.value.trim() }),
    })
    lookupResults.value = lookupResults.value.map((r) => (r.id === item.id ? data.data : r))
    if (rescheduleRow.value?.id === item.id) rescheduleRow.value = null
    cancelTarget.value = null
    lookupNotice.value = `${item.reference} has been cancelled.`
    notify(lookupNotice.value, 'success')
    await loadSlots()
  } catch (err) {
    lookupError.value = formatApiError(err, 'Unable to cancel appointment.')
  } finally {
    lookupActionLoading.value = false
  }
}

watch(rescheduleDate, () => {
  if (rescheduleRow.value) loadRescheduleSlots()
})

watch(
  () => form.vehicle_make,
  (nextMake) => {
    const models = vehicleModelsByMake[nextMake] || []
    if (nextMake === 'Other') {
      selectedModelOption.value = '__other__'
      form.vehicle_model = customVehicleModel.value.trim()
      return
    }
    if (!models.includes(selectedModelOption.value)) {
      selectedModelOption.value = ''
      customVehicleModel.value = ''
      form.vehicle_model = ''
    }
  }
)

watch(selectedModelOption, (val) => {
  if (val === '__other__') {
    form.vehicle_model = customVehicleModel.value.trim()
  } else {
    form.vehicle_model = val
  }
})

watch(customVehicleModel, (val) => {
  if (selectedModelOption.value === '__other__' || form.vehicle_make === 'Other') {
    form.vehicle_model = val.trim()
  }
})

watch(
  () => form.preferred_date,
  async () => {
    await loadSlots()
    await loadMechanics()
  }
)

watch(
  () => form.time_slot,
  () => {
    loadMechanics()
  }
)

onMounted(async () => {
  loadServices()
  await loadSlots()
  loadMechanics()
})
</script>

<template>
  <div id="top" class="portal-page">
    <!-- Top Navigation -->
    <header class="portal-nav">
      <div class="portal-container portal-nav-inner">
        <RouterLink
          to="/login"
          class="portal-brand portal-brand-link"
          aria-label="Pitstop Auto Hub — Staff and Admin Login"
          title="Staff & Admin Login"
        >
          <PitstopLogo theme="dark" size="md" />
        </RouterLink>

        <div class="portal-nav-actions">
          <button type="button" class="portal-gold-btn" @click="myAppointmentsOpen = true">
            <Calendar class="w-4 h-4" />
            My Appointments
          </button>
        </div>
      </div>
    </header>

    <!-- Hero Banner -->
    <section class="portal-hero">
      <img
        src="/images/hero-car.jpg"
        alt="Pitstop Auto Hub Service Bay"
        class="portal-hero-bg"
        @error="$event.target.style.display = 'none'"
      />
      <div class="portal-hero-overlay" />
      <div class="portal-hero-glow" />

      <div class="portal-container portal-hero-content">
        <div class="portal-pill">
          <Wrench class="w-3.5 h-3.5" />
          SCHEDULE YOUR SERVICE
        </div>

        <h1>
          Book an Appointment
          <span>Get Your Car Back on the Road</span>
        </h1>

        <p>
          Choose your service, pick an open bay schedule, and let our certified mechanics handle the rest with transparent pricing.
        </p>

        <div class="portal-hero-btns">
          <button type="button" class="portal-gold-btn portal-btn-lg" @click="openBookModal()">
            <Calendar class="w-4 h-4" />
            Appointment
            <ArrowRight class="w-4 h-4" />
          </button>
          <button type="button" class="portal-ghost-btn" @click="openExploreModal()">
            <Images class="w-4 h-4" />
            Explore Services
          </button>
        </div>

        <div class="portal-hero-meta">
          <span><Check class="w-3.5 h-3.5" /> Live bay availability</span>
          <span><Check class="w-3.5 h-3.5" /> Upfront labor estimates</span>
          <span><Check class="w-3.5 h-3.5" /> Mon–Sat · 8:00 AM – 5:30 PM</span>
        </div>
      </div>
    </section>

    <!-- Professional Footer -->
    <footer id="contact" class="portal-footer">
      <div class="portal-container portal-footer-top">
        <div class="portal-footer-brand">
          <RouterLink
            to="/login"
            class="portal-brand portal-brand-link"
            aria-label="Pitstop Auto Hub — Staff and Admin Login"
            title="Staff & Admin Login"
          >
            <PitstopLogo theme="dark" size="md" />
          </RouterLink>
          <p>
            Precision automotive maintenance, transparent estimates, and real-time service tracking from drop-off to pickup.
          </p>
        </div>

        <div class="portal-footer-col">
          <h4>Customer Portal</h4>
          <button type="button" @click="openBookModal()">Book an Appointment</button>
          <button type="button" @click="openExploreModal()">Explore Services</button>
          <button type="button" @click="myAppointmentsOpen = true">My Appointments</button>
        </div>

        <div class="portal-footer-col">
          <h4>Workshop Hours</h4>
          <span>Monday – Saturday</span>
          <span>8:00 AM – 5:30 PM</span>
          <span class="portal-footer-status">
            <span class="portal-status-dot" />
            Accepting Online Bookings
          </span>
        </div>
      </div>

      <div class="portal-container portal-footer-bottom">
        <span>© {{ new Date().getFullYear() }} Pitstop Auto Hub. All rights reserved.</span>
        <span>Precision Service · Trusted Work</span>
      </div>
    </footer>

    <!-- Explore Services & Work Gallery Modal -->
    <div v-if="exploreModalOpen" class="modal-backdrop" @click.self="exploreModalOpen = false">
      <div class="modal-card modal-explore">
        <div class="modal-head portal-modal-head">
          <div>
            <small class="portal-modal-kicker">WORKSHOP SHOWCASE</small>
            <h3>{{ exploreService ? exploreService.name : 'Explore Available Services' }}</h3>
          </div>
          <button type="button" class="icon-btn" @click="exploreModalOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <!-- Explore List View -->
          <div v-if="!exploreService" class="portal-step1-wrap">
            <p class="text-xs text-slate-600 m-0">
              Click any service to see photos of how our mechanics perform the job:
            </p>

            <div v-if="servicesLoading" class="empty">Loading services...</div>

            <div v-else class="portal-service-showcase">
              <button
                v-for="svc in services"
                :key="svc.id"
                type="button"
                class="portal-service-card"
                @click="exploreService = svc"
              >
                <div class="portal-service-top">
                  <img
                    v-if="photosForService(svc.name).length"
                    :src="photosForService(svc.name)[0].src"
                    :alt="svc.name"
                    class="portal-thumb"
                  />
                  <span v-else class="portal-service-art">
                    <component :is="serviceIcon(svc.name)" class="w-5 h-5" />
                  </span>
                  <span class="portal-price-pill">{{ formatCurrency(svc.base_price) }}</span>
                </div>

                <div class="portal-service-copy">
                  <b>{{ svc.name }}</b>
                  <small>{{ svc.description || 'Professional workshop inspection & repair.' }}</small>
                </div>

                <div class="portal-service-foot">
                  <span class="flex items-center gap-1">
                    <Images class="w-3.5 h-3.5" />
                    {{ photosForService(svc.name).length ? `${photosForService(svc.name).length} photo(s)` : 'Preview available' }}
                  </span>
                  <span class="portal-book-link">View Work →</span>
                </div>
              </button>
            </div>
          </div>

          <!-- Explore Service Work Gallery View -->
          <div v-else class="portal-step1-wrap">
            <div class="portal-selected-bar">
              <div>
                <button type="button" class="outline mb-2" @click="exploreService = null">
                  <ArrowLeft class="w-3.5 h-3.5" /> Back to Services
                </button>
                <div class="text-sm font-bold text-slate-900">
                  {{ exploreService.name }} — {{ formatCurrency(exploreService.base_price) }} · Est.
                  {{ exploreService.labor_hours }} hrs
                </div>
                <small class="text-slate-600">{{ exploreService.description }}</small>
              </div>
              <button type="button" class="portal-gold-btn" @click="bookFromExplore(exploreService)">
                <Calendar class="w-4 h-4" />
                Book This Service
                <ArrowRight class="w-4 h-4" />
              </button>
            </div>

            <div v-if="photosForService(exploreService.name).length" class="portal-gallery-grid">
              <button
                v-for="photo in photosForService(exploreService.name)"
                :key="photo.src"
                type="button"
                class="portal-gallery-card"
                @click="lightboxPhoto = photo"
              >
                <img :src="photo.src" :alt="photo.caption" />
                <span>{{ photo.caption }}</span>
              </button>
            </div>

            <div v-else class="portal-empty-gallery">
              <div class="portal-placeholder-art" role="img" :aria-label="`${exploreService.name} photo placeholder`">
                <div class="portal-placeholder-grid" />
                <span class="portal-placeholder-icon">
                  <component :is="serviceIcon(exploreService.name)" class="w-10 h-10" />
                </span>
                <span class="portal-placeholder-label">PITSTOP AUTO HUB · SERVICE PREVIEW</span>
              </div>
              <b>{{ exploreService.name }} photo placeholder</b>
              <small>Add your workshop photos to this service gallery when they are ready. You can still reserve a slot anytime.</small>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Photo Lightbox -->
    <div v-if="lightboxPhoto" class="modal-backdrop" @click.self="lightboxPhoto = null">
      <div class="modal-card modal-lightbox">
        <div class="modal-head portal-modal-head">
          <h3>{{ lightboxPhoto.caption }}</h3>
          <button type="button" class="icon-btn" @click="lightboxPhoto = null">
            <X class="w-4 h-4" />
          </button>
        </div>
        <div class="modal-body">
          <img :src="lightboxPhoto.src" :alt="lightboxPhoto.caption" class="w-full rounded-lg max-h-[80vh] object-contain bg-slate-950" />
        </div>
      </div>
    </div>

    <!-- Book Now Modal (Step 1: Choose Service -> Step 2: Customer Fill-Up -> Step 3: Online Downpayment -> Step 4: Confirmed) -->
    <div v-if="bookModalOpen" class="modal-backdrop" @click.self="bookModalOpen = false">
      <div class="modal-card modal-book">
        <div class="modal-head portal-modal-head">
          <div>
            <small class="portal-modal-kicker">PITSTOP AUTO HUB</small>
            <h3>
              {{
                modalStep === 1
                  ? 'Select a Service'
                  : modalStep === 2
                    ? 'Customer & Schedule Details'
                    : modalStep === 3
                      ? 'Online Downpayment Checkout'
                      : 'Appointment & Payment Confirmed'
              }}
            </h3>
          </div>
          <button type="button" class="icon-btn" @click="bookModalOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <!-- 4-Step Indicator -->
          <div class="portal-steps">
            <div class="portal-step" :class="{ active: modalStep >= 1 }">
              <span>1</span>
              <small>Service</small>
            </div>
            <div class="portal-step-line" :class="{ active: modalStep >= 2 }" />
            <div class="portal-step" :class="{ active: modalStep >= 2 }">
              <span>2</span>
              <small>Details &amp; Schedule</small>
            </div>
            <div class="portal-step-line" :class="{ active: modalStep >= 3 }" />
            <div class="portal-step" :class="{ active: modalStep >= 3 }">
              <span>3</span>
              <small>Downpayment</small>
            </div>
            <div class="portal-step-line" :class="{ active: modalStep >= 4 }" />
            <div class="portal-step" :class="{ active: modalStep >= 4 }">
              <span>4</span>
              <small>Confirmed</small>
            </div>
          </div>

          <!-- STEP 1: Service Selection Grid -->
          <div v-if="modalStep === 1" class="portal-step1-wrap">
            <p class="text-xs text-slate-600 m-0">
              Choose the service your vehicle needs to proceed to the booking form:
            </p>

            <div v-if="servicesLoading" class="empty">Loading available services...</div>

            <div v-else class="portal-service-showcase">
              <button
                v-for="svc in services"
                :key="svc.id"
                type="button"
                class="portal-service-card"
                @click="chooseService(svc)"
              >
                <div class="portal-service-top">
                  <span class="portal-service-art">
                    <component :is="serviceIcon(svc.name)" class="w-5 h-5" />
                  </span>
                  <span class="portal-price-pill">{{ formatCurrency(svc.base_price) }}</span>
                </div>

                <div class="portal-service-copy">
                  <b>{{ svc.name }}</b>
                  <small>{{ svc.description || 'Professional workshop inspection & repair.' }}</small>
                </div>

                <div class="portal-service-foot">
                  <span>Est. {{ svc.labor_hours }} hrs</span>
                  <span class="portal-book-link">Select →</span>
                </div>
              </button>
            </div>
          </div>

          <!-- STEP 2: Customer, Vehicle & Schedule Fill-up Form -->
          <form v-else-if="modalStep === 2" class="portal-form" @submit.prevent="proceedToPaymentStep">
            <div v-if="submitError" class="alert-banner">{{ submitError }}</div>

            <!-- Interactive Services Selector right inside Step 2 -->
            <div class="portal-subcard">
              <div class="portal-subcard-title justify-between">
                <span class="flex items-center gap-2">
                  <Wrench class="w-4 h-4" />
                  <span>Services to Avail <em>*</em></span>
                </span>
                <span class="text-xs font-bold" style="color: #e44732">
                  {{ selectedServices.length }} selected · Est. {{ formatCurrency(totalEstimate) }}
                </span>
              </div>

              <div class="portal-step2-services">
                <button
                  v-for="svc in services"
                  :key="svc.id"
                  type="button"
                  class="portal-step2-svc"
                  :class="{ selected: form.service_ids.includes(svc.id) }"
                  @click="toggleServiceInForm(svc)"
                >
                  <span class="portal-step2-check">
                    <Check v-if="form.service_ids.includes(svc.id)" class="w-3 h-3" />
                  </span>
                  <div class="portal-step2-svc-text">
                    <b>{{ svc.name }}</b>
                    <small>{{ formatCurrency(svc.base_price) }} · {{ svc.labor_hours }}h</small>
                  </div>
                </button>
              </div>
              <span v-if="fieldErrors.service_ids" class="field-error">{{ fieldErrors.service_ids[0] }}</span>
            </div>

            <div class="portal-form-split">
              <!-- Customer Info -->
              <div class="portal-subcard">
                <div class="portal-subcard-title">
                  <User class="w-4 h-4" />
                  <span>Customer Information</span>
                </div>

                <div class="field">
                  <label for="cust-name">Full Name <em>*</em></label>
                  <input id="cust-name" v-model="form.full_name" type="text" placeholder="Enter your full name" required />
                  <span v-if="fieldErrors.full_name" class="field-error">{{ fieldErrors.full_name[0] }}</span>
                </div>

                <div class="field">
                  <label for="cust-phone">Phone Number <em>*</em></label>
                  <input id="cust-phone" v-model="form.phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="e.g. 09XX XXX XXXX" required />
                  <span v-if="fieldErrors.phone" class="field-error">{{ fieldErrors.phone[0] }}</span>
                </div>

                <div class="field">
                  <label for="cust-email">Email Address (Gmail) <em>*</em></label>
                  <input id="cust-email" v-model="form.email" type="email" placeholder="example@gmail.com" required />
                  <div
                    v-if="customerEmailSuggestion"
                    class="mt-1.5 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs text-amber-900"
                  >
                    <span>
                      Did you mean <strong>{{ customerEmailSuggestion.suggestedEmail }}</strong>?
                    </span>
                    <button
                      type="button"
                      class="rounded-md border border-amber-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-amber-900 hover:border-amber-600"
                      @click="form.email = customerEmailSuggestion.suggestedEmail"
                    >
                      Use @{{ customerEmailSuggestion.suggestedDomain }}
                    </button>
                  </div>
                  <span v-if="fieldErrors.email" class="field-error">{{ fieldErrors.email[0] }}</span>
                </div>
              </div>

              <!-- Vehicle Info -->
              <div class="portal-subcard">
                <div class="portal-subcard-title">
                  <CarFront class="w-4 h-4" />
                  <span>Vehicle Information</span>
                </div>

                <div class="field">
                  <label for="veh-make">Vehicle Make <em>*</em></label>
                  <select id="veh-make" v-model="form.vehicle_make" required>
                    <option value="">Select make</option>
                    <option v-for="make in vehicleMakes" :key="make" :value="make">{{ make }}</option>
                  </select>
                  <span v-if="fieldErrors.vehicle_make" class="field-error">{{ fieldErrors.vehicle_make[0] }}</span>
                </div>

                <div class="field">
                  <label for="veh-model">Model <em>*</em></label>
                  <input
                    v-if="form.vehicle_make === 'Other'"
                    id="veh-model"
                    v-model="customVehicleModel"
                    type="text"
                    placeholder="Enter vehicle model"
                    required
                  />
                  <template v-else>
                    <select
                      id="veh-model"
                      v-model="selectedModelOption"
                      :disabled="!form.vehicle_make"
                      required
                    >
                      <option value="">
                        {{ form.vehicle_make ? `Select ${form.vehicle_make} model` : 'Select make first' }}
                      </option>
                      <option v-for="model in availableModels" :key="model" :value="model">
                        {{ model }}
                      </option>
                      <option v-if="form.vehicle_make" value="__other__">Other (Specify model)</option>
                    </select>
                    <input
                      v-if="selectedModelOption === '__other__'"
                      v-model="customVehicleModel"
                      type="text"
                      class="mt-2"
                      placeholder="Specify vehicle model"
                      required
                    />
                  </template>
                  <span v-if="fieldErrors.vehicle_model" class="field-error">{{ fieldErrors.vehicle_model[0] }}</span>
                </div>

                <div class="field">
                  <label for="veh-plate">Plate Number <em>*</em></label>
                  <input id="veh-plate" v-model="form.plate_no" type="text" placeholder="ABC 1234" required />
                  <span v-if="fieldErrors.plate_no" class="field-error">{{ fieldErrors.plate_no[0] }}</span>
                </div>
              </div>
            </div>

            <!-- Schedule & Notes -->
            <div class="portal-subcard">
              <div class="portal-subcard-title">
                <Calendar class="w-4 h-4" />
                <span>Appointment Schedule</span>
              </div>

              <div class="portal-form-split">
                <div class="field">
                  <label for="appt-date">Preferred Date <em>*</em></label>
                  <input id="appt-date" v-model="form.preferred_date" type="date" :min="today" required />
                  <span v-if="fieldErrors.preferred_date" class="field-error">{{ fieldErrors.preferred_date[0] }}</span>
                </div>

                <div class="field">
                  <label for="appt-slot">Available Time Slot <em>*</em></label>
                  <select id="appt-slot" v-model="form.time_slot" :disabled="slotsLoading" required>
                    <option value="">{{ slotsLoading ? 'Loading slots...' : 'Select time slot' }}</option>
                    <option
                      v-for="slot in slots"
                      :key="slot.value"
                      :value="slot.value"
                      :disabled="!slot.available"
                    >
                      {{ slot.label }} ({{ bayLabel(slot) }})
                    </option>
                  </select>
                  <span v-if="fieldErrors.time_slot" class="field-error">{{ fieldErrors.time_slot[0] }}</span>
                </div>
              </div>

              <div class="field mt-2">
                <label for="appt-mechanic">Preferred Mechanic</label>
                <select id="appt-mechanic" v-model="form.mechanic_id">
                  <option value="">Any available mechanic</option>
                  <optgroup v-if="availableMechanics.length" label="Available Mechanics">
                    <option v-for="mech in availableMechanics" :key="mech.id" :value="mech.id">
                      {{ mech.full_name }} — {{ mech.position }} (Available)
                    </option>
                  </optgroup>
                  <optgroup v-if="unavailableMechanics.length" label="Not Available Mechanics">
                    <option v-for="mech in unavailableMechanics" :key="mech.id" :value="mech.id" disabled>
                      {{ mech.full_name }} — {{ mech.position }} ({{ mech.availability_label || 'Not Available' }})
                    </option>
                  </optgroup>
                </select>
                <span v-if="fieldErrors.mechanic_id" class="field-error">{{ fieldErrors.mechanic_id[0] }}</span>

                <div
                  v-if="mechanics.length"
                  class="mt-1.5 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50/80 px-3 py-2 text-xs"
                >
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 font-semibold text-emerald-700">
                      <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" />
                      Available ({{ availableMechanics.length }})
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 font-semibold text-rose-700">
                      <span class="h-1.5 w-1.5 rounded-full bg-rose-500" />
                      Not Available ({{ unavailableMechanics.length }})
                    </span>
                  </div>
                  <span class="text-[11px] text-slate-500">
                    {{ selectedMechanic ? `Selected: ${selectedMechanic.position}` : 'Auto-assigns best available mechanic' }}
                  </span>
                </div>
              </div>

              <div class="field mt-2">
                <label for="appt-notes">Additional Notes (Optional)</label>
                <textarea
                  id="appt-notes"
                  v-model="form.notes"
                  placeholder="Describe the issue or any special request..."
                />
              </div>
            </div>

            <div class="rounded-xl border border-rose-200 bg-rose-50/70 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
              <div class="text-slate-700">
                <strong class="text-slate-900">Required 50% Downpayment:</strong>
                <span class="ml-1 font-extrabold text-rose-700">{{ formatCurrency(downpaymentAmount) }}</span>
                <span class="text-slate-500 ml-1">(of {{ formatCurrency(totalEstimate) }} estimated total)</span>
              </div>
              <span class="text-[11px] font-semibold text-slate-600">
                Pay via Debit/Credit Card or QR Code in next step
              </span>
            </div>

            <button type="submit" class="portal-gold-btn portal-submit-btn">
              <CreditCard class="w-4 h-4" />
              Continue to Downpayment ({{ formatCurrency(downpaymentAmount) }})
              <ArrowRight class="w-4 h-4" />
            </button>
          </form>

          <!-- STEP 3: Online Downpayment (Debit/Credit Card on Left + QR Code on Side) -->
          <form v-else-if="modalStep === 3" class="portal-form" @submit.prevent="submitAppointment">
            <div v-if="submitError" class="alert-banner">{{ submitError }}</div>

            <!-- Booking & Payment Option Bar -->
            <div class="portal-subcard">
              <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200">
                <div class="text-xs text-slate-700">
                  <strong class="text-slate-900">{{ selectedServices.map((s) => s.name).join(', ') }}</strong>
                  <span class="text-slate-500">
                    · {{ form.vehicle_make }} {{ form.vehicle_model }} ({{ form.plate_no.toUpperCase() }})
                    · {{ form.preferred_date }} {{ form.time_slot }}
                  </span>
                </div>
                <span class="text-xs font-bold text-slate-800">
                  Est. Total: {{ formatCurrency(totalEstimate) }}
                </span>
              </div>

              <div class="portal-pay-options">
                <button
                  type="button"
                  class="portal-pay-opt"
                  :class="{ active: form.payment_option === 'downpayment' }"
                  @click="form.payment_option = 'downpayment'"
                >
                  <div>
                    <span class="portal-pay-radio">
                      <Check v-if="form.payment_option === 'downpayment'" class="w-3 h-3" />
                    </span>
                    <div>
                      <b>50% Downpayment (Required Minimum)</b>
                      <small>Balance of {{ formatCurrency(totalEstimate - downpaymentAmount) }} payable at workshop</small>
                    </div>
                  </div>
                  <strong>{{ formatCurrency(downpaymentAmount) }}</strong>
                </button>

                <button
                  type="button"
                  class="portal-pay-opt"
                  :class="{ active: form.payment_option === 'full' }"
                  @click="form.payment_option = 'full'"
                >
                  <div>
                    <span class="portal-pay-radio">
                      <Check v-if="form.payment_option === 'full'" class="w-3 h-3" />
                    </span>
                    <div>
                      <b>100% Full Payment</b>
                      <small>Settle full estimated service labor upfront</small>
                    </div>
                  </div>
                  <strong>{{ formatCurrency(totalEstimate) }}</strong>
                </button>
              </div>
            </div>

            <!-- Side-by-Side Checkout: Card Form (Left) + QR Code Panel (Right Side) -->
            <div class="portal-payment-grid">
              <!-- LEFT: Debit / Credit Card Form -->
              <div
                class="portal-pay-panel"
                :class="{ selected: form.payment_channel === 'card' }"
                @click="form.payment_channel = 'card'"
              >
                <div class="portal-pay-panel-head">
                  <div class="flex items-center gap-2">
                    <span class="portal-pay-radio">
                      <Check v-if="form.payment_channel === 'card'" class="w-3 h-3" />
                    </span>
                    <CreditCard class="w-4 h-4 text-rose-600" />
                    <b>Debit / Credit Card</b>
                  </div>
                  <div class="flex items-center gap-1">
                    <span
                      class="portal-card-brand"
                      :class="{ highlight: detectedCardBrand === 'VISA' }"
                    >
                      VISA
                    </span>
                    <span
                      class="portal-card-brand"
                      :class="{ highlight: detectedCardBrand === 'Mastercard' }"
                    >
                      MC
                    </span>
                    <span
                      v-if="detectedCardBrand === 'AMEX'"
                      class="portal-card-brand highlight"
                    >
                      AMEX
                    </span>
                  </div>
                </div>

                <p class="text-[11px] text-slate-500 m-0">
                  Enter your debit or credit card details to deduct
                  <strong class="text-slate-800">{{ formatCurrency(payableNow) }}</strong> for your booking.
                </p>

                <div class="field">
                  <label for="card-holder">
                    Cardholder Name <em v-if="form.payment_channel === 'card'">*</em>
                  </label>
                  <input
                    id="card-holder"
                    v-model="form.cardholder_name"
                    type="text"
                    placeholder="JUAN DELA CRUZ"
                    autocomplete="cc-name"
                    :required="form.payment_channel === 'card'"
                    @focus="form.payment_channel = 'card'"
                  />
                  <span v-if="fieldErrors.cardholder_name" class="field-error">
                    {{ fieldErrors.cardholder_name[0] }}
                  </span>
                </div>

                <div class="field">
                  <label for="card-number">
                    Card Number <em v-if="form.payment_channel === 'card'">*</em>
                  </label>
                  <input
                    id="card-number"
                    :value="form.card_number"
                    type="text"
                    inputmode="numeric"
                    maxlength="23"
                    placeholder="4111 2222 3333 4444"
                    autocomplete="cc-number"
                    :required="form.payment_channel === 'card'"
                    @focus="form.payment_channel = 'card'"
                    @input="onCardNumberInput"
                  />
                  <span v-if="fieldErrors.card_number" class="field-error">
                    {{ fieldErrors.card_number[0] }}
                  </span>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                  <div class="field">
                    <label for="card-expiry">
                      Expiry (MM/YY) <em v-if="form.payment_channel === 'card'">*</em>
                    </label>
                    <input
                      id="card-expiry"
                      :value="form.card_expiry"
                      type="text"
                      inputmode="numeric"
                      maxlength="5"
                      placeholder="08/29"
                      autocomplete="cc-exp"
                      :required="form.payment_channel === 'card'"
                      @focus="form.payment_channel = 'card'"
                      @input="onCardExpiryInput"
                    />
                    <span v-if="fieldErrors.card_expiry" class="field-error">
                      {{ fieldErrors.card_expiry[0] }}
                    </span>
                  </div>

                  <div class="field">
                    <label for="card-cvv">
                      CVV / CVC <em v-if="form.payment_channel === 'card'">*</em>
                    </label>
                    <input
                      id="card-cvv"
                      :value="form.card_cvv"
                      type="password"
                      inputmode="numeric"
                      maxlength="4"
                      placeholder="•••"
                      autocomplete="cc-csc"
                      :required="form.payment_channel === 'card'"
                      @focus="form.payment_channel = 'card'"
                      @input="onCardCvvInput"
                    />
                    <span v-if="fieldErrors.card_cvv" class="field-error">
                      {{ fieldErrors.card_cvv[0] }}
                    </span>
                  </div>
                </div>

                <div class="portal-pay-security">
                  <ShieldCheck class="w-4 h-4 shrink-0 text-emerald-600" />
                  <span>
                    Protected demo checkout — raw card numbers and CVV are never stored in the database (only masked last 4 digits).
                  </span>
                </div>
              </div>

              <!-- RIGHT SIDE: Scan QR Code Payment -->
              <div
                class="portal-pay-panel portal-qr-panel"
                :class="{ selected: form.payment_channel === 'qr' }"
                @click="form.payment_channel = 'qr'"
              >
                <div class="portal-pay-panel-head">
                  <div class="flex items-center gap-2">
                    <span class="portal-pay-radio">
                      <Check v-if="form.payment_channel === 'qr'" class="w-3 h-3" />
                    </span>
                    <QrCode class="w-4 h-4 text-rose-600" />
                    <b>Or Pay via QR Code</b>
                  </div>
                  <span class="portal-qr-tag">QR Ph</span>
                </div>

                <div class="portal-wallet-tabs" @click.stop>
                  <button
                    v-for="wallet in ['GCash', 'Maya', 'Bank Transfer']"
                    :key="wallet"
                    type="button"
                    class="portal-wallet-btn"
                    :class="{ active: form.qr_wallet === wallet }"
                    @click="form.payment_channel = 'qr'; form.qr_wallet = wallet"
                  >
                    {{ wallet === 'Bank Transfer' ? 'InstaPay / Bank' : wallet }}
                  </button>
                </div>

                <div class="portal-qr-box">
                  <svg
                    viewBox="-1.5 -1.5 24 24"
                    class="portal-qr-svg"
                    role="img"
                    :aria-label="`Pitstop Auto Hub ${form.qr_wallet} QR Code for ${formatCurrency(payableNow)}`"
                  >
                    <rect x="-1.5" y="-1.5" width="24" height="24" rx="1.4" fill="#ffffff" />
                    <rect
                      v-for="cell in qrModules"
                      :key="cell.key"
                      :x="cell.x"
                      :y="cell.y"
                      width="0.96"
                      height="0.96"
                      fill="#0f172a"
                    />
                  </svg>
                  <div class="text-center">
                    <div class="text-xs font-extrabold text-slate-900">
                      PITSTOP AUTO HUB
                    </div>
                    <div class="text-[11px] text-slate-500">
                      {{ form.qr_wallet }} · Acct: 0917-000-0001
                    </div>
                    <div class="mt-1 inline-block rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 text-xs font-extrabold text-rose-700">
                      Scan &amp; Pay {{ formatCurrency(payableNow) }}
                    </div>
                  </div>
                </div>

                <div class="field">
                  <label for="qr-ref">
                    {{ form.qr_wallet }} Reference No. <em v-if="form.payment_channel === 'qr'">*</em>
                  </label>
                  <input
                    id="qr-ref"
                    v-model="form.qr_reference_no"
                    type="text"
                    maxlength="60"
                    placeholder="Enter payment reference no. (e.g. 901827364)"
                    :required="form.payment_channel === 'qr'"
                    @focus="form.payment_channel = 'qr'"
                  />
                  <span v-if="fieldErrors.qr_reference_no" class="field-error">
                    {{ fieldErrors.qr_reference_no[0] }}
                  </span>
                </div>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
              <button type="button" class="outline" :disabled="submitting" @click="modalStep = 2">
                <ArrowLeft class="w-4 h-4" />
                Back to Details
              </button>

              <button type="submit" class="portal-gold-btn portal-btn-lg" :disabled="submitting">
                <CreditCard v-if="form.payment_channel === 'card'" class="w-4 h-4" />
                <QrCode v-else class="w-4 h-4" />
                {{
                  submitting
                    ? 'Processing Payment & Booking...'
                    : form.payment_channel === 'card'
                      ? `Deduct ${formatCurrency(payableNow)} & Confirm Booking`
                      : `Submit QR Payment (${formatCurrency(payableNow)}) & Book`
                }}
                <ArrowRight class="w-4 h-4" />
              </button>
            </div>
          </form>

          <!-- STEP 4: Confirmation State -->
          <div v-else-if="confirmation" class="portal-confirmed">
            <div class="portal-confirmed-icon">
              <CheckCircle2 class="w-10 h-10" />
            </div>
            <h3>Booking Submitted!</h3>
            <p>
              Your booking reference is <strong>{{ confirmation.reference }}</strong>. Your booking summary was emailed. The payment receipt will be emailed after your payment is verified.
            </p>

            <div class="portal-confirmed-grid">
              <div><small>SERVICE</small><b>{{ confirmation.service }}</b></div>
              <div><small>STATUS</small><span class="badge warn">{{ confirmation.status }}</span></div>
              <div><small>SCHEDULE</small><b>{{ formatSlotTime(confirmation.appointment_at) }}</b></div>
              <div><small>MECHANIC</small><b>{{ confirmation.mechanic || 'Any available mechanic' }}</b></div>
              <div>
                <small>VEHICLE</small>
                <b>
                  {{ confirmation.vehicle?.make }} {{ confirmation.vehicle?.model }} ({{
                    confirmation.vehicle?.plate_no
                  }})
                </b>
              </div>
              <div v-if="confirmation.payment">
                <small>INVOICE REF</small>
                <b>{{ confirmation.payment.invoice_reference || '—' }}</b>
              </div>
              <div v-if="confirmation.payment">
                <small>DOWNPAYMENT RECORD</small>
                <b class="text-emerald-700">
                  {{ formatCurrency(confirmation.payment.amount_paid) }}
                  ({{ confirmation.payment.channel_label }})
                </b>
              </div>
              <div v-if="confirmation.payment">
                <small>REMAINING BALANCE</small>
                <b>
                  {{ formatCurrency(confirmation.payment.balance_due) }}
                  <span class="text-xs font-normal text-slate-500">
                    ({{ confirmation.payment.reference_no }})
                  </span>
                </b>
              </div>
            </div>

            <div class="portal-confirmed-actions">
              <button
                type="button"
                class="portal-gold-btn"
                @click="bookModalOpen = false; myAppointmentsOpen = true; searchAppointments()"
              >
                View in My Appointments
              </button>
              <button type="button" class="outline" @click="resetBooking">
                Book Another Service
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- My Appointments Lookup Modal -->
    <div v-if="myAppointmentsOpen" class="modal-backdrop" @click.self="myAppointmentsOpen = false">
      <div class="modal-card modal-wide">
        <div class="modal-head portal-modal-head">
          <div>
            <small class="portal-modal-kicker">PITSTOP AUTO HUB</small>
            <h3>My Repair Updates</h3>
          </div>
          <button type="button" class="icon-btn" @click="myAppointmentsOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <p class="text-xs text-slate-600 m-0">
            Enter your plate number and the email address or phone number registered with the shop to see repair status and uploaded inspection photos.
          </p>

          <form class="portal-form-split" @submit.prevent="searchAppointments">
            <div class="field">
              <label for="lookup-plate">Plate Number</label>
              <input id="lookup-plate" v-model="lookupPlate" type="text" placeholder="ABC 1234" required />
            </div>
            <div class="field">
              <label for="lookup-contact">Email or Phone Number</label>
              <input id="lookup-contact" v-model="lookupContact" type="text" placeholder="example@gmail.com or 09xxxxxxxxx" required />
            </div>
            <div class="flex items-end">
              <button type="submit" class="portal-gold-btn w-full justify-center" :disabled="lookupLoading">
                <Search class="w-4 h-4" />
                {{ lookupLoading ? 'Checking...' : 'Check Status' }}
              </button>
            </div>
          </form>

          <div v-if="lookupError" class="alert-banner">{{ lookupError }}</div>
          <div v-if="lookupNotice" class="success-banner">{{ lookupNotice }}</div>

          <form
            v-if="rescheduleRow"
            class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-3"
            @submit.prevent="submitReschedule"
          >
            <div class="flex items-center justify-between gap-2">
              <strong class="text-xs text-slate-800">
                Reschedule {{ rescheduleRow.reference }} ({{ rescheduleRow.service }})
              </strong>
              <button type="button" class="icon-btn" @click="rescheduleRow = null">
                <X class="w-3.5 h-3.5" />
              </button>
            </div>
            <div class="portal-form-split">
              <div class="field">
                <label for="resched-date">New Date</label>
                <input id="resched-date" v-model="rescheduleDate" type="date" :min="today" required />
              </div>
              <div class="field">
                <label for="resched-slot">New Time Slot</label>
                <select id="resched-slot" v-model="rescheduleSlot" :disabled="rescheduleSlotsLoading" required>
                  <option value="">{{ rescheduleSlotsLoading ? 'Loading slots...' : 'Select time slot' }}</option>
                  <option
                    v-for="slot in rescheduleSlots"
                    :key="slot.value"
                    :value="slot.value"
                    :disabled="!slot.available"
                  >
                    {{ slot.label }} ({{ bayLabel(slot) }})
                  </option>
                </select>
              </div>
            </div>
            <div class="flex justify-end gap-2">
              <button type="button" class="outline" @click="rescheduleRow = null">Cancel</button>
              <button type="submit" class="portal-gold-btn" :disabled="lookupActionLoading">
                {{ lookupActionLoading ? 'Saving...' : 'Save New Schedule' }}
              </button>
            </div>
          </form>

          <div v-if="lookupResults.length" class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>REFERENCE</th>
                  <th>SERVICE</th>
                  <th>VEHICLE</th>
                  <th>MECHANIC</th>
                  <th>SCHEDULE</th>
                  <th>PAYMENT</th>
                  <th>STATUS</th>
                  <th>REPAIR PHOTOS</th>
                  <th>ACTIONS</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in lookupResults" :key="item.id">
                  <td><b>{{ item.reference }}</b></td>
                  <td>{{ item.service }}</td>
                  <td>{{ item.vehicle }}</td>
                  <td>{{ item.mechanic || 'Unassigned' }}</td>
                  <td>{{ formatSlotTime(item.appointment_at) }}</td>
                  <td>
                    <b class="text-emerald-700">Paid {{ formatCurrency(item.amount_paid || 0) }}</b>
                    <small>
                      {{
                        Number(item.balance_due || 0) > 0
                          ? `Bal: ${formatCurrency(item.balance_due)}`
                          : 'Fully Paid'
                      }}
                    </small>
                  </td>
                  <td><span class="badge" :class="item.status === 'Confirmed' || item.status === 'Completed' ? 'good' : item.status === 'Ready for Pickup' || item.status === 'Quality Check' ? 'blue' : item.status === 'Cancelled' ? 'muted' : 'warn'">{{ item.status }}</span></td>
                  <td>
                    <div v-if="item.photos?.length" class="flex flex-wrap gap-2">
                      <a v-for="photo in item.photos" :key="photo.id" :href="photo.url" target="_blank" rel="noopener noreferrer" :title="photo.caption || 'Repair photo'">
                        <img :src="photo.url" :alt="photo.caption || 'Repair inspection photo'" class="h-16 w-16 rounded-lg border border-slate-200 object-cover" />
                      </a>
                    </div>
                    <span v-else class="text-xs text-slate-400">No photos shared yet</span>
                  </td>
                  <td>
                    <div v-if="item.status === 'Pending'" class="row-actions">
                      <button
                        type="button"
                        class="icon-btn"
                        :disabled="lookupActionLoading"
                        @click="openReschedule(item)"
                      >
                        Reschedule
                      </button>
                      <button
                        type="button"
                        class="icon-btn danger"
                        :disabled="lookupActionLoading"
                        @click="cancelAppointment(item)"
                      >
                        Cancel
                      </button>
                    </div>
                    <span v-else class="text-xs text-slate-400">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else-if="lookupSearched && !lookupLoading" class="empty">
            No repairs matched that plate number and customer contact.
          </div>
        </div>
      </div>
    </div>
    <ConfirmDialog
      :open="!!cancelTarget"
      title="Cancel this appointment?"
      :message="cancelTarget ? `Cancel appointment ${cancelTarget.reference}? Only pending appointments can be cancelled online.` : ''"
      confirm-label="Cancel appointment"
      danger
      :busy="lookupActionLoading"
      @cancel="cancelTarget = null"
      @confirm="confirmCancelAppointment"
    />
  </div>
</template>

<style scoped>
.portal-page {
  min-height: 100vh;
  background: #f4f5f7;
  color: #202633;
  display: flex;
  flex-direction: column;
}

.portal-container {
  max-width: 1220px;
  margin: 0 auto;
  padding: 0 24px;
  width: 100%;
}

.portal-nav {
  background: rgba(13, 19, 32, 0.94);
  backdrop-filter: blur(12px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  position: sticky;
  top: 0;
  z-index: 30;
}

.portal-nav-inner {
  height: 72px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.portal-brand {
  display: flex;
  align-items: center;
  gap: 11px;
  color: #fff;
}

.portal-brand-link {
  width: fit-content;
  cursor: pointer;
  transition: transform 0.18s ease, opacity 0.18s ease;
}

.portal-brand-link:hover {
  transform: translateY(-1px);
}

.portal-brand-link:hover :deep(.pitstop-icon-wrap) {
  transform: scale(1.04);
  box-shadow: 0 8px 18px rgba(239, 99, 59, 0.5);
}

.portal-brand-link:hover :deep(.pit-part) {
  color: #f8fafc;
}

.portal-brand b {
  display: block;
  font-size: 18px;
  letter-spacing: -0.02em;
  line-height: 1.1;
}

.portal-brand small {
  display: block;
  font-size: 9px;
  letter-spacing: 1.6px;
  color: #9da7b7;
}

.portal-logo-badge {
  width: 38px;
  height: 38px;
  border-radius: 10px;
  background: linear-gradient(135deg, #ef5945, #d63b26);
  color: #ffffff;
  display: grid;
  place-items: center;
  box-shadow: 0 6px 14px rgba(228, 71, 50, 0.35);
}

.portal-links {
  display: flex;
  gap: 30px;
  font-size: 13px;
  font-weight: 600;
  color: #aeb8c7;
}

.portal-links a {
  position: relative;
  padding: 6px 0;
  transition: color 0.15s;
}

.portal-links a:hover,
.portal-links a.active {
  color: #ffffff;
}

.portal-links a.active::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  bottom: -2px;
  height: 2px;
  border-radius: 2px;
  background: #e44732;
}

.portal-nav-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}

.portal-gold-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 0;
  border-radius: 9px;
  background: linear-gradient(180deg, #ef5945, #dc3f2a);
  color: #ffffff;
  padding: 9px 17px;
  font-size: 12px;
  font-weight: 700;
  box-shadow: 0 8px 20px rgba(228, 71, 50, 0.32);
  transition: transform 0.15s, filter 0.15s;
}

.portal-gold-btn:hover:not(:disabled) {
  filter: brightness(1.06);
  transform: translateY(-1px);
}

.portal-gold-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.portal-btn-lg {
  padding: 13px 24px;
  font-size: 13px;
}

.portal-ghost-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 1px solid rgba(255, 255, 255, 0.28);
  background: rgba(17, 24, 39, 0.6);
  backdrop-filter: blur(8px);
  color: #f8fafc;
  border-radius: 9px;
  padding: 12px 22px;
  font-size: 13px;
  font-weight: 600;
  transition: border-color 0.15s, color 0.15s, background 0.15s;
}

.portal-ghost-btn:hover {
  border-color: #ff705c;
  color: #ff705c;
  background: rgba(228, 71, 50, 0.08);
}

.portal-hero {
  position: relative;
  flex: 1;
  display: flex;
  align-items: center;
  background: linear-gradient(115deg, #0d1320, #1b2538 60%, #111827);
  color: #fff;
  padding: 72px 0 84px;
  overflow: hidden;
}

.portal-hero-bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: right center;
  opacity: 0.72;
}

.portal-hero-overlay {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(95deg, #0d1320 0%, rgba(13, 19, 32, 0.92) 44%, rgba(13, 19, 32, 0.18) 100%),
    linear-gradient(180deg, transparent 65%, rgba(13, 19, 32, 0.85) 100%);
}

.portal-hero-glow {
  position: absolute;
  right: 12%;
  top: 15%;
  width: 420px;
  height: 420px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(228, 71, 50, 0.18), transparent 70%);
  pointer-events: none;
}

.portal-hero-content {
  position: relative;
  z-index: 2;
}

.portal-pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 1px solid rgba(255, 112, 92, 0.4);
  background: rgba(228, 71, 50, 0.14);
  color: #ff8573;
  padding: 6px 14px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 1.2px;
}

.portal-hero h1 {
  font-size: clamp(32px, 4vw, 48px);
  line-height: 1.1;
  letter-spacing: -0.025em;
  margin: 18px 0 14px;
  font-weight: 800;
  max-width: 680px;
}

.portal-hero h1 span {
  display: block;
  color: #ff705c;
  font-weight: 700;
  margin-top: 4px;
}

.portal-hero p {
  color: #c2ccd9;
  font-size: 15px;
  line-height: 1.65;
  max-width: 500px;
  margin-bottom: 26px;
}

.portal-hero-btns {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
}

.portal-hero-meta {
  margin-top: 26px;
  display: flex;
  flex-wrap: wrap;
  gap: 18px;
  font-size: 12px;
  color: #cbd5e1;
}

.portal-hero-meta span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.portal-hero-meta svg {
  color: #ff705c;
}

.modal-book {
  width: min(960px, 95vw);
}

.modal-explore {
  width: min(1220px, 95vw);
  min-height: 82vh;
  max-height: 92vh;
  display: flex;
  flex-direction: column;
}

.modal-explore .modal-body {
  flex: 1;
  padding: 24px 28px;
  align-content: start;
}

.modal-lightbox {
  width: min(1120px, 95vw);
  max-height: 92vh;
}

.portal-modal-head {
  background: #111827;
  color: #fff;
}

.portal-modal-head h3 {
  color: #fff;
}

.portal-modal-kicker {
  display: block;
  font-size: 10px;
  letter-spacing: 1.2px;
  color: #ff705c;
  font-weight: 700;
}

.portal-steps {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  padding-bottom: 10px;
  border-bottom: 1px solid #eef2f6;
}

.portal-step {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #94a3b8;
  font-weight: 700;
}

.portal-step span {
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: #e2e8f0;
  color: #475569;
  display: grid;
  place-items: center;
  font-size: 12px;
}

.portal-step.active {
  color: #111827;
}

.portal-step.active span {
  background: #e44732;
  color: #fff;
}

.portal-step-line {
  width: 44px;
  height: 2px;
  background: #e2e8f0;
}

.portal-step-line.active {
  background: #e44732;
}

.portal-step1-wrap {
  display: grid;
  gap: 14px;
}

.portal-service-showcase {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}

.portal-service-card {
  text-align: left;
  background: #fff;
  border: 1.5px solid #e8eaf0;
  border-radius: 14px;
  padding: 20px;
  min-height: 180px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  transition: transform 0.15s, border-color 0.15s, box-shadow 0.15s;
}

.portal-service-card:hover {
  transform: translateY(-2px);
  border-color: #e44732;
  background: #fff8f7;
  box-shadow: 0 10px 24px rgba(228, 71, 50, 0.14);
}

.portal-service-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.portal-service-art {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  background: #111827;
  color: #ff705c;
  display: grid;
  place-items: center;
}

.portal-placeholder-art {
  position: relative;
  width: min(100%, 560px);
  min-height: 210px;
  overflow: hidden;
  display: grid;
  place-items: center;
  border: 1px solid rgba(255, 112, 92, 0.28);
  border-radius: 16px;
  color: #ff705c;
  background: radial-gradient(circle at 72% 30%, rgba(228, 71, 50, 0.25), transparent 35%), linear-gradient(135deg, #111827, #202c40);
}

.portal-placeholder-grid {
  position: absolute;
  inset: 0;
  opacity: 0.18;
  background-image: linear-gradient(rgba(255,255,255,.2) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.2) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: linear-gradient(90deg, transparent, #000);
}

.portal-placeholder-icon {
  position: relative;
  display: grid;
  width: 76px;
  height: 76px;
  place-items: center;
  border: 1px solid rgba(255, 112, 92, 0.4);
  border-radius: 20px;
  background: rgba(17, 24, 39, 0.7);
}

.portal-placeholder-label {
  position: absolute;
  right: 14px;
  bottom: 12px;
  color: #cbd5e1;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: .14em;
}

.portal-thumb {
  width: 48px;
  height: 40px;
  border-radius: 8px;
  object-fit: cover;
  border: 1px solid #e8eaf0;
}

.portal-price-pill {
  background: #fff0ed;
  border: 1px solid #f7c7c0;
  color: #c83c2b;
  padding: 3px 9px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 800;
}

.portal-service-copy {
  display: grid;
  gap: 4px;
  flex: 1;
}

.portal-service-copy b {
  font-size: 14px;
  color: #111827;
}

.portal-service-copy small {
  font-size: 11px;
  color: #64748b;
  line-height: 1.4;
}

.portal-service-foot {
  padding-top: 8px;
  border-top: 1px solid #f1f5f9;
  display: flex;
  justify-content: space-between;
  font-size: 11px;
  color: #64748b;
}

.portal-book-link {
  color: #e44732;
  font-weight: 800;
}

.portal-gallery-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}

.portal-gallery-card {
  border: 1px solid #e8eaf0;
  border-radius: 14px;
  overflow: hidden;
  background: #fff;
  text-align: left;
  padding: 0;
  transition: transform 0.15s, box-shadow 0.15s;
}

.portal-gallery-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 28px rgba(17, 24, 39, 0.14);
}

.portal-gallery-card img {
  width: 100%;
  height: 250px;
  object-fit: cover;
  display: block;
}

.portal-gallery-card span {
  display: block;
  padding: 11px 14px;
  font-size: 13px;
  font-weight: 700;
  color: #111827;
}

.portal-empty-gallery {
  background: #f8fafc;
  border: 1.5px dashed #cbd5e1;
  border-radius: 14px;
  min-height: 360px;
  padding: 40px 24px;
  text-align: center;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 10px;
}

.portal-empty-gallery b {
  font-size: 14px;
  color: #111827;
}

.portal-empty-gallery small {
  font-size: 12px;
  color: #64748b;
  line-height: 1.6;
}

.portal-empty-gallery code {
  background: #e2e8f0;
  color: #0f172a;
  padding: 2px 6px;
  border-radius: 5px;
  font-size: 11px;
}

.portal-step2-services {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
}

.portal-step2-svc {
  text-align: left;
  background: #ffffff;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  padding: 9px 11px;
  display: flex;
  align-items: center;
  gap: 9px;
  transition: border-color 0.15s, background 0.15s;
}

.portal-step2-svc:hover {
  border-color: #e44732;
}

.portal-step2-svc.selected {
  border-color: #e44732;
  background: #fff5f3;
}

.portal-step2-check {
  width: 18px;
  height: 18px;
  border-radius: 5px;
  border: 1.5px solid #cbd5e1;
  display: grid;
  place-items: center;
  flex-shrink: 0;
  color: #ffffff;
  background: #ffffff;
}

.portal-step2-svc.selected .portal-step2-check {
  background: #e44732;
  border-color: #e44732;
}

.portal-step2-svc-text {
  display: grid;
  gap: 1px;
}

.portal-step2-svc-text b {
  font-size: 12px;
  color: #111827;
}

.portal-step2-svc-text small {
  font-size: 10px;
  color: #64748b;
  font-weight: 600;
}

.portal-selected-bar {
  background: #fff5f3;
  border: 1px solid #f7c7c0;
  border-radius: 10px;
  padding: 12px 14px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.portal-form {
  display: grid;
  gap: 12px;
}

.portal-form-split {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.portal-subcard {
  background: #f8fafc;
  border: 1px solid #e8eaf0;
  border-radius: 12px;
  padding: 14px;
  display: grid;
  gap: 10px;
}

.portal-subcard-title {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 13px;
  font-weight: 800;
  color: #111827;
  padding-bottom: 6px;
  border-bottom: 1px solid #e8eaf0;
}

.portal-subcard label em {
  font-style: normal;
  color: #e44732;
}

.portal-submit-btn {
  width: 100%;
  justify-content: center;
  padding: 13px;
  font-size: 14px;
}

.portal-pay-options {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.portal-pay-opt {
  text-align: left;
  background: #ffffff;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  padding: 10px 12px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  transition: border-color 0.15s, background 0.15s;
}

.portal-pay-opt > div {
  display: flex;
  align-items: flex-start;
  gap: 9px;
}

.portal-pay-opt b {
  display: block;
  font-size: 12px;
  color: #111827;
}

.portal-pay-opt small {
  display: block;
  font-size: 10.5px;
  color: #64748b;
  margin-top: 1px;
}

.portal-pay-opt strong {
  font-size: 14px;
  font-weight: 800;
  color: #111827;
  white-space: nowrap;
}

.portal-pay-opt.active {
  border-color: #e44732;
  background: #fff5f3;
}

.portal-pay-opt.active strong {
  color: #c83c2b;
}

.portal-pay-radio {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 1.5px solid #cbd5e1;
  background: #ffffff;
  color: #ffffff;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}

.portal-pay-opt.active .portal-pay-radio,
.portal-pay-panel.selected .portal-pay-radio {
  background: #e44732;
  border-color: #e44732;
}

.portal-payment-grid {
  display: grid;
  grid-template-columns: 1.15fr 0.85fr;
  gap: 14px;
  align-items: stretch;
}

.portal-pay-panel {
  background: #ffffff;
  border: 1.5px solid #e2e8f0;
  border-radius: 13px;
  padding: 15px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  cursor: pointer;
  transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
}

.portal-pay-panel:hover {
  border-color: #cbd5e1;
}

.portal-pay-panel.selected {
  border-color: #e44732;
  background: #fffdfc;
  box-shadow: 0 8px 22px rgba(228, 71, 50, 0.11);
}

.portal-pay-panel label em {
  font-style: normal;
  color: #e44732;
}

.portal-pay-panel-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding-bottom: 8px;
  border-bottom: 1px solid #eef2f6;
}

.portal-pay-panel-head b {
  font-size: 13px;
  color: #111827;
}

.portal-card-brand {
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.5px;
  padding: 2px 7px;
  border-radius: 5px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  color: #475569;
}

.portal-card-brand.highlight {
  border-color: #e44732;
  background: #fff0ed;
  color: #c83c2b;
}

.portal-pay-security {
  margin-top: auto;
  display: flex;
  align-items: flex-start;
  gap: 7px;
  border-radius: 9px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  padding: 8px 10px;
  font-size: 11px;
  color: #475569;
  line-height: 1.4;
}

.portal-qr-tag {
  font-size: 10px;
  font-weight: 800;
  padding: 2px 8px;
  border-radius: 999px;
  background: #0f172a;
  color: #ffffff;
}

.portal-wallet-tabs {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 5px;
}

.portal-wallet-btn {
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  color: #475569;
  border-radius: 7px;
  padding: 5px 6px;
  font-size: 11px;
  font-weight: 700;
  transition: all 0.15s;
}

.portal-wallet-btn.active {
  border-color: #0f172a;
  background: #0f172a;
  color: #ffffff;
}

.portal-qr-box {
  background: #f8fafc;
  border: 1px dashed #cbd5e1;
  border-radius: 11px;
  padding: 12px;
  display: grid;
  justify-items: center;
  gap: 8px;
}

.portal-qr-svg {
  width: 144px;
  height: 144px;
  border-radius: 10px;
  border: 1px solid #e2e8f0;
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
}

.portal-confirmed {
  text-align: center;
  padding: 20px 10px;
  display: grid;
  gap: 14px;
}

.portal-confirmed-icon {
  width: 64px;
  height: 64px;
  border-radius: 50%;
  background: #ecfdf3;
  color: #059669;
  margin: 0 auto;
  display: grid;
  place-items: center;
}

.portal-confirmed h3 {
  margin: 0;
  font-size: 22px;
  font-weight: 800;
}

.portal-confirmed p {
  margin: 0;
  font-size: 13px;
  color: #475569;
}

.portal-confirmed-grid {
  text-align: left;
  background: #f8fafc;
  border: 1px solid #e8eaf0;
  border-radius: 12px;
  padding: 16px;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.portal-confirmed-grid small {
  display: block;
  font-size: 10px;
  font-weight: 700;
  color: #64748b;
  margin-bottom: 3px;
}

.portal-confirmed-actions {
  display: flex;
  justify-content: center;
  gap: 10px;
  flex-wrap: wrap;
}

.portal-footer {
  background: #0b1120;
  color: #cbd5e1;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
}

.portal-footer-top {
  padding-top: 40px;
  padding-bottom: 32px;
  display: grid;
  grid-template-columns: 1.6fr 1fr 1fr;
  gap: 32px;
}

.portal-footer-brand p {
  margin: 14px 0 0;
  max-width: 340px;
  font-size: 13px;
  line-height: 1.6;
  color: #94a3b8;
}

.portal-footer-col {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
}

.portal-footer-col h4 {
  margin: 0 0 4px;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1.2px;
  text-transform: uppercase;
  color: #f8fafc;
}

.portal-footer-col button {
  background: transparent;
  border: 0;
  padding: 0;
  font-size: 13px;
  color: #94a3b8;
  cursor: pointer;
  transition: color 0.15s;
}

.portal-footer-col button:hover {
  color: #ff705c;
}

.portal-footer-col span {
  font-size: 13px;
  color: #94a3b8;
}

.portal-footer-status {
  margin-top: 4px;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #34d399 !important;
  font-size: 12px !important;
  font-weight: 600;
}

.portal-status-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #34d399;
  box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.2);
}

.portal-footer-bottom {
  border-top: 1px solid rgba(255, 255, 255, 0.08);
  padding-top: 16px;
  padding-bottom: 18px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  font-size: 12px;
  color: #64748b;
}

@media (max-width: 980px) {
  .portal-service-showcase,
  .portal-gallery-grid,
  .portal-step2-services {
    grid-template-columns: repeat(2, 1fr);
  }
  .portal-footer-top {
    grid-template-columns: 1fr 1fr;
  }
}

@media (max-width: 680px) {
  .portal-links {
    display: none;
  }
  .portal-service-showcase,
  .portal-gallery-grid,
  .portal-step2-services,
  .portal-form-split,
  .portal-pay-options,
  .portal-payment-grid,
  .portal-confirmed-grid,
  .portal-footer-top {
    grid-template-columns: 1fr;
  }
}
</style>
