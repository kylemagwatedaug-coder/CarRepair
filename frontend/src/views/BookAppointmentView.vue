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
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency } from '@/config/modules'
import { vehicleMakes, vehicleModelsByMake } from '@/config/vehicleCatalog'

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
const lookupEmail = ref('')
const lookupLoading = ref(false)
const lookupError = ref('')
const lookupResults = ref([])
const lookupSearched = ref(false)
const lookupNotice = ref('')
const lookupActionLoading = ref(false)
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
  email: '',
  vehicle_make: '',
  vehicle_model: '',
  plate_no: '',
  preferred_date: today,
  time_slot: '',
  mechanic_id: '',
  notes: '',
})

const availableModels = computed(() => vehicleModelsByMake[form.vehicle_make] || [])

const selectedServices = computed(() =>
  services.value.filter((s) => form.service_ids.includes(s.id))
)

const availableMechanics = computed(() => mechanics.value.filter((m) => m.available))
const unavailableMechanics = computed(() => mechanics.value.filter((m) => !m.available))

const totalEstimate = computed(() =>
  selectedServices.value.reduce((sum, s) => sum + Number(s.base_price || 0), 0)
)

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
    const { data } = await api.post('/public/appointments', {
      ...form,
      mechanic_id: form.mechanic_id ? Number(form.mechanic_id) : null,
      notes: form.notes.trim() || null,
    })
    confirmation.value = data.data
    modalStep.value = 3
    lookupPlate.value = data.data.vehicle?.plate_no || form.plate_no
    lookupEmail.value = form.email.trim()
    await loadSlots()
  } catch (err) {
    submitError.value = formatApiError(err, 'Unable to confirm appointment. Please check your entries.')
    fieldErrors.value = err?.response?.data?.errors || {}
  } finally {
    submitting.value = false
  }
}

function resetBooking() {
  confirmation.value = null
  submitError.value = ''
  fieldErrors.value = {}
  form.notes = ''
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
        email: lookupEmail.value.trim(),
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
      email: lookupEmail.value.trim(),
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
  if (!window.confirm(`Cancel appointment ${item.reference}?`)) return
  lookupActionLoading.value = true
  lookupError.value = ''
  lookupNotice.value = ''
  try {
    const { data } = await api.post(`/public/appointments/${item.id}/cancel`, {
      plate_no: lookupPlate.value.trim(),
      email: lookupEmail.value.trim(),
    })
    lookupResults.value = lookupResults.value.map((r) => (r.id === item.id ? data.data : r))
    if (rescheduleRow.value?.id === item.id) rescheduleRow.value = null
    lookupNotice.value = `${item.reference} has been cancelled.`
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
        <a href="#top" class="portal-brand">
          <span class="portal-logo-badge"><Wrench class="w-5 h-5" /></span>
          <span>
            <b>CarRepair</b>
            <small>AUTO SERVICE CENTER</small>
          </span>
        </a>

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
        alt="CarRepair Auto Service Bay"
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
          <div class="portal-brand">
            <span class="portal-logo-badge"><Wrench class="w-5 h-5" /></span>
            <span>
              <b>CarRepair</b>
              <small>AUTO SERVICE CENTER</small>
            </span>
          </div>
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
        <span>© {{ new Date().getFullYear() }} CarRepair Auto Service Center. All rights reserved.</span>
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
                    {{ photosForService(svc.name).length }} photo(s)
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
              <Images class="w-8 h-8 mx-auto" style="color: #e44732" />
              <b>No workshop photos available yet for {{ exploreService.name }}</b>
              <small>
                Photos of this service will be added soon. You can still reserve a slot anytime.
              </small>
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

    <!-- Book Now Modal (Step 1: Choose Service -> Step 2: Customer Fill-Up -> Step 3: Confirmed) -->
    <div v-if="bookModalOpen" class="modal-backdrop" @click.self="bookModalOpen = false">
      <div class="modal-card modal-book">
        <div class="modal-head portal-modal-head">
          <div>
            <small class="portal-modal-kicker">CARREPAIR AUTO SERVICE CENTER</small>
            <h3>
              {{
                modalStep === 1
                  ? 'Select a Service'
                  : modalStep === 2
                    ? 'Customer & Schedule Details'
                    : 'Appointment Confirmed'
              }}
            </h3>
          </div>
          <button type="button" class="icon-btn" @click="bookModalOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <!-- 3-Step Indicator -->
          <div class="portal-steps">
            <div class="portal-step" :class="{ active: modalStep >= 1 }">
              <span>1</span>
              <small>Service</small>
            </div>
            <div class="portal-step-line" :class="{ active: modalStep >= 2 }" />
            <div class="portal-step" :class="{ active: modalStep >= 2 }">
              <span>2</span>
              <small>Fill Up & Schedule</small>
            </div>
            <div class="portal-step-line" :class="{ active: modalStep >= 3 }" />
            <div class="portal-step" :class="{ active: modalStep >= 3 }">
              <span>3</span>
              <small>Confirm</small>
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
          <form v-else-if="modalStep === 2" class="portal-form" @submit.prevent="submitAppointment">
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
                  <label for="cust-email">Email Address (Gmail) <em>*</em></label>
                  <input id="cust-email" v-model="form.email" type="email" placeholder="example@gmail.com" required />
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
                <label for="appt-mechanic">Preferred Mechanic (Optional)</label>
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
                  class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs"
                >
                  <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 p-2.5 space-y-1.5">
                    <div class="font-bold text-emerald-800">
                      Available ({{ availableMechanics.length }})
                    </div>
                    <div v-if="availableMechanics.length" class="flex flex-wrap gap-1">
                      <button
                        v-for="mech in availableMechanics"
                        :key="`avail-${mech.id}`"
                        type="button"
                        class="rounded-md border px-2 py-0.5 text-[11px] font-medium transition"
                        :class="
                          String(form.mechanic_id) === String(mech.id)
                            ? 'border-emerald-700 bg-emerald-700 text-white'
                            : 'border-emerald-200 bg-white text-emerald-800 hover:border-emerald-500'
                        "
                        @click="form.mechanic_id = mech.id"
                      >
                        {{ mech.full_name }} · {{ mech.position.replace(' Mechanic', '') }}
                      </button>
                    </div>
                    <div v-else class="text-[11px] text-emerald-700">No mechanics available for this slot.</div>
                  </div>

                  <div class="rounded-lg border border-rose-200 bg-rose-50/70 p-2.5 space-y-1.5">
                    <div class="font-bold text-rose-800">
                      Not Available ({{ unavailableMechanics.length }})
                    </div>
                    <div v-if="unavailableMechanics.length" class="flex flex-wrap gap-1">
                      <span
                        v-for="mech in unavailableMechanics"
                        :key="`unavail-${mech.id}`"
                        class="rounded-md border border-rose-200 bg-white px-2 py-0.5 text-[11px] text-rose-700"
                      >
                        {{ mech.full_name }} · {{ mech.availability_label || 'Not Available' }}
                      </span>
                    </div>
                    <div v-else class="text-[11px] text-slate-500">All mechanics are available for this schedule.</div>
                  </div>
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

            <button type="submit" class="portal-gold-btn portal-submit-btn" :disabled="submitting">
              <Calendar class="w-4 h-4" />
              {{ submitting ? 'Submitting Booking...' : 'Submit Appointment' }}
              <ArrowRight class="w-4 h-4" />
            </button>
          </form>

          <!-- STEP 3: Confirmation State -->
          <div v-else-if="confirmation" class="portal-confirmed">
            <div class="portal-confirmed-icon">
              <CheckCircle2 class="w-10 h-10" />
            </div>
            <h3>Booking Received!</h3>
            <p>
              Your booking reference is <strong>{{ confirmation.reference }}</strong>. We sent a summary to your email and will notify you once confirmed.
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
            <small class="portal-modal-kicker">CARREPAIR AUTO SERVICE CENTER</small>
            <h3>My Appointments</h3>
          </div>
          <button type="button" class="icon-btn" @click="myAppointmentsOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <p class="text-xs text-slate-600 m-0">
            Enter your vehicle plate number and the email address used when booking to check your appointment status.
          </p>

          <form class="portal-form-split" @submit.prevent="searchAppointments">
            <div class="field">
              <label for="lookup-plate">Plate Number</label>
              <input id="lookup-plate" v-model="lookupPlate" type="text" placeholder="ABC 1234" required />
            </div>
            <div class="field">
              <label for="lookup-email">Email Address</label>
              <input id="lookup-email" v-model="lookupEmail" type="email" placeholder="example@gmail.com" required />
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
                  <th>STATUS</th>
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
                  <td><span class="badge" :class="item.status === 'Confirmed' || item.status === 'Completed' ? 'good' : item.status === 'Ready for Pickup' || item.status === 'Quality Check' ? 'blue' : item.status === 'Cancelled' ? 'muted' : 'warn'">{{ item.status }}</span></td>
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
            No scheduled appointments matched that plate number and email address.
          </div>
        </div>
      </div>
    </div>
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
  .portal-confirmed-grid,
  .portal-footer-top {
    grid-template-columns: 1fr;
  }
}
</style>
