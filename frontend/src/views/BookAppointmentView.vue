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
  Settings,
  Clock,
  Headphones,
  X,
  CheckCircle2,
  Search,
  Images,
} from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency } from '@/config/modules'

const today = new Date().toISOString().slice(0, 10)

// Auto-load all workshop photos dropped into frontend/src/assets/services/<service-slug>/
const servicePhotoModules = import.meta.glob(
  '@/assets/services/**/*.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}',
  { eager: true, import: 'default' }
)

const services = ref([])
const servicesLoading = ref(true)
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
const lookupPhone = ref('')
const lookupLoading = ref(false)
const lookupError = ref('')
const lookupResults = ref([])
const lookupSearched = ref(false)

const vehicleMakes = [
  'Toyota',
  'Honda',
  'Mitsubishi',
  'Nissan',
  'Ford',
  'Suzuki',
  'Hyundai',
  'Kia',
  'Mazda',
  'Isuzu',
  'Chevrolet',
  'BMW',
  'Mercedes-Benz',
  'Other',
]

const form = reactive({
  service_id: null,
  full_name: '',
  phone: '',
  email: '',
  vehicle_make: '',
  vehicle_model: '',
  plate_no: '',
  preferred_date: today,
  time_slot: '',
  notes: '',
})

const selectedService = computed(() =>
  services.value.find((s) => s.id === form.service_id) || null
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
    form.service_id = preselectedServiceId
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
  form.service_id = svc.id
  submitError.value = ''
  fieldErrors.value = {}
  modalStep.value = 2
  loadSlots()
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
      email: form.email.trim() || null,
      notes: form.notes.trim() || null,
    })
    confirmation.value = data.data
    modalStep.value = 3
    lookupPlate.value = data.data.vehicle?.plate_no || form.plate_no
    lookupPhone.value = form.phone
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
  lookupLoading.value = true
  lookupSearched.value = true
  try {
    const { data } = await api.get('/public/appointments', {
      params: {
        plate_no: lookupPlate.value.trim(),
        phone: lookupPhone.value.trim(),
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

watch(
  () => form.preferred_date,
  () => {
    loadSlots()
  }
)

onMounted(() => {
  loadServices()
  loadSlots()
})
</script>

<template>
  <div id="top" class="portal-page">
    <!-- Top Navigation -->
    <header class="portal-nav">
      <div class="portal-container portal-nav-inner">
        <a href="#top" class="portal-brand">
          <span class="portal-logo-badge"><Settings class="w-5 h-5" /></span>
          <span>
            <b>CarRepair</b>
            <small>AUTO SERVICE CENTER</small>
          </span>
        </a>

        <nav class="portal-links">
          <a href="#top" class="active" @click.prevent="scrollToSection('top')">Home</a>
          <a href="#why-us" @click.prevent="scrollToSection('why-us')">About Us</a>
          <a href="#contact" @click.prevent="scrollToSection('contact')">Contact</a>
        </nav>

        <div class="portal-nav-actions">
          <RouterLink to="/login" class="portal-staff-btn" title="Staff Portal Sign In">
            <User class="w-4 h-4" />
            <span class="hidden sm:inline">Staff</span>
          </RouterLink>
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
          Choose your service, select a date and time, and let our experts take care of the rest.
        </p>

        <div class="portal-hero-btns">
          <button type="button" class="portal-gold-btn portal-btn-lg" @click="openBookModal()">
            <Calendar class="w-4 h-4" />
            Book Now
            <ArrowRight class="w-4 h-4" />
          </button>
          <button type="button" class="portal-ghost-btn" @click="openExploreModal()">
            Explore Services
          </button>
        </div>
      </div>
    </section>

    <!-- Clean About / How It Works Section -->
    <main id="why-us" class="portal-container portal-about-section">
      <div class="portal-about-grid">
        <div class="portal-about-card">
          <span class="portal-eyebrow">STEP 01</span>
          <h3>Choose Your Service</h3>
          <p>Click <b>Book Now</b> and pick from Oil Change, Brake Repair, Engine Repair, Electrical, or Maintenance.</p>
        </div>
        <div class="portal-about-card">
          <span class="portal-eyebrow">STEP 02</span>
          <h3>Fill Up & Pick a Slot</h3>
          <p>Enter your contact details, vehicle plate number, and choose an open workshop bay time slot.</p>
        </div>
        <div class="portal-about-card">
          <span class="portal-eyebrow">STEP 03</span>
          <h3>Track Anytime</h3>
          <p>Get your reference code right away and check live repair progress anytime via <b>My Appointments</b>.</p>
        </div>
      </div>
    </main>

    <!-- Bottom Feature Strip -->
    <footer id="contact" class="portal-footer">
      <div class="portal-container portal-footer-grid">
        <div class="portal-feature">
          <span><CarFront class="w-5 h-5" /></span>
          <div>
            <b>Expert Mechanics</b>
            <small>Skilled and experienced team</small>
          </div>
        </div>
        <div class="portal-feature">
          <span><Cog class="w-5 h-5" /></span>
          <div>
            <b>Quality Parts</b>
            <small>Reliable and genuine parts</small>
          </div>
        </div>
        <div class="portal-feature">
          <span><Clock class="w-5 h-5" /></span>
          <div>
            <b>Fast Service</b>
            <small>Get back on the road sooner</small>
          </div>
        </div>
        <div class="portal-feature">
          <span><Headphones class="w-5 h-5" /></span>
          <div>
            <b>Customer Support</b>
            <small>Mon–Sat · 8:00 AM – 5:30 PM</small>
          </div>
        </div>
        <div class="portal-tagline">
          Drive Safe,<br />We'll Take Care of the Rest!
        </div>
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
              <Images class="w-8 h-8 text-amber-600 mx-auto" />
              <b>No workshop photos added yet for {{ exploreService.name }}</b>
              <small>
                Drop your <code>.jpg</code>, <code>.png</code>, or <code>.webp</code> images inside:
                <br />
                <code>frontend/src/assets/services/{{ serviceSlug(exploreService.name) }}/</code>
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

            <div class="portal-selected-bar">
              <div>
                <small class="text-slate-500 block text-[10px] font-bold">SELECTED SERVICE</small>
                <b>{{ selectedService?.name }}</b>
                <span class="text-amber-700 font-bold ml-2">
                  {{ formatCurrency(selectedService?.base_price) }} · {{ selectedService?.labor_hours }} hrs
                </span>
              </div>
              <button type="button" class="outline" @click="modalStep = 1">
                <ArrowLeft class="w-3.5 h-3.5" /> Change Service
              </button>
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
                  <input id="cust-phone" v-model="form.phone" type="text" placeholder="09XXXXXXXXX" required />
                  <span v-if="fieldErrors.phone" class="field-error">{{ fieldErrors.phone[0] }}</span>
                </div>

                <div class="field">
                  <label for="cust-email">Email Address</label>
                  <input id="cust-email" v-model="form.email" type="email" placeholder="Enter your email" />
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
                  <input id="veh-model" v-model="form.vehicle_model" type="text" placeholder="Enter model (e.g. Vios)" required />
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
              {{ submitting ? 'Confirming Appointment...' : 'Confirm Appointment' }}
              <ArrowRight class="w-4 h-4" />
            </button>
          </form>

          <!-- STEP 3: Confirmation State -->
          <div v-else-if="confirmation" class="portal-confirmed">
            <div class="portal-confirmed-icon">
              <CheckCircle2 class="w-10 h-10" />
            </div>
            <h3>Appointment Confirmed!</h3>
            <p>
              Your booking reference is <strong>{{ confirmation.reference }}</strong>. We will see you at your scheduled time.
            </p>

            <div class="portal-confirmed-grid">
              <div><small>SERVICE</small><b>{{ confirmation.service }}</b></div>
              <div><small>STATUS</small><span class="badge warn">{{ confirmation.status }}</span></div>
              <div><small>SCHEDULE</small><b>{{ formatSlotTime(confirmation.appointment_at) }}</b></div>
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
        <div class="modal-head">
          <h3>My Appointments</h3>
          <button type="button" class="icon-btn" @click="myAppointmentsOpen = false">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="modal-body">
          <p class="text-xs text-slate-600 m-0">
            Enter your vehicle plate number and the phone number used when booking to check your appointment status.
          </p>

          <form class="portal-form-split" @submit.prevent="searchAppointments">
            <div class="field">
              <label for="lookup-plate">Plate Number</label>
              <input id="lookup-plate" v-model="lookupPlate" type="text" placeholder="ABC 1234" required />
            </div>
            <div class="field">
              <label for="lookup-phone">Phone Number</label>
              <input id="lookup-phone" v-model="lookupPhone" type="text" placeholder="09XXXXXXXXX" required />
            </div>
            <div class="flex items-end">
              <button type="submit" class="portal-gold-btn w-full justify-center" :disabled="lookupLoading">
                <Search class="w-4 h-4" />
                {{ lookupLoading ? 'Checking...' : 'Check Status' }}
              </button>
            </div>
          </form>

          <div v-if="lookupError" class="alert-banner">{{ lookupError }}</div>

          <div v-if="lookupResults.length" class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>REFERENCE</th>
                  <th>SERVICE</th>
                  <th>VEHICLE</th>
                  <th>SCHEDULE</th>
                  <th>STATUS</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in lookupResults" :key="item.id">
                  <td><b>{{ item.reference }}</b></td>
                  <td>{{ item.service }}</td>
                  <td>{{ item.vehicle }}</td>
                  <td>{{ formatSlotTime(item.appointment_at) }}</td>
                  <td><span class="badge warn">{{ item.status }}</span></td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else-if="lookupSearched && !lookupLoading" class="empty">
            No scheduled appointments matched that plate number and phone number.
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.portal-page {
  min-height: 100vh;
  background: #f3f5f8;
  color: #162238;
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
  background: #0b1628;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  position: sticky;
  top: 0;
  z-index: 30;
}

.portal-nav-inner {
  height: 70px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.portal-brand {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #fff;
}

.portal-brand b {
  display: block;
  font-size: 18px;
  line-height: 1.1;
}

.portal-brand small {
  display: block;
  font-size: 9px;
  letter-spacing: 1.4px;
  color: #dfb04f;
}

.portal-logo-badge {
  width: 38px;
  height: 38px;
  border-radius: 10px;
  background: linear-gradient(135deg, #e5b95c, #c48b26);
  color: #0b1628;
  display: grid;
  place-items: center;
}

.portal-links {
  display: flex;
  gap: 28px;
  font-size: 13px;
  font-weight: 600;
  color: #cbd5e1;
}

.portal-links a:hover,
.portal-links a.active {
  color: #dfb04f;
}

.portal-nav-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}

.portal-staff-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1px solid rgba(255, 255, 255, 0.2);
  color: #e2e8f0;
  border-radius: 999px;
  padding: 8px 13px;
  font-size: 12px;
  font-weight: 600;
}

.portal-staff-btn:hover {
  border-color: #dfb04f;
  color: #dfb04f;
}

.portal-gold-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 0;
  border-radius: 9px;
  background: linear-gradient(180deg, #e8be63, #cfa03a);
  color: #141c2b;
  padding: 9px 16px;
  font-size: 12px;
  font-weight: 800;
  box-shadow: 0 6px 18px rgba(207, 160, 58, 0.28);
}

.portal-gold-btn:hover:not(:disabled) {
  filter: brightness(1.05);
}

.portal-gold-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.portal-btn-lg {
  padding: 12px 22px;
  font-size: 13px;
}

.portal-ghost-btn {
  border: 1px solid rgba(255, 255, 255, 0.35);
  background: rgba(11, 22, 40, 0.55);
  color: #f8fafc;
  border-radius: 9px;
  padding: 11px 20px;
  font-size: 13px;
  font-weight: 600;
}

.portal-ghost-btn:hover {
  border-color: #dfb04f;
  color: #dfb04f;
}

.portal-hero {
  position: relative;
  background: #0b1628;
  color: #fff;
  padding: 84px 0 92px;
  overflow: hidden;
}

.portal-hero-bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: right center;
  opacity: 0.58;
}

.portal-hero-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    90deg,
    #0b1628 0%,
    rgba(11, 22, 40, 0.92) 45%,
    rgba(11, 22, 40, 0.3) 100%
  );
}

.portal-hero-content {
  position: relative;
  z-index: 2;
}

.portal-pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 1px solid rgba(223, 176, 79, 0.5);
  background: rgba(223, 176, 79, 0.12);
  color: #e8be63;
  padding: 6px 14px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 1px;
}

.portal-hero h1 {
  font-size: clamp(34px, 4.5vw, 54px);
  line-height: 1.08;
  margin: 18px 0 14px;
  font-weight: 800;
  max-width: 680px;
}

.portal-hero h1 span {
  display: block;
  color: #dfb04f;
  font-weight: 700;
}

.portal-hero p {
  color: #cbd5e1;
  font-size: 15px;
  max-width: 500px;
  margin-bottom: 26px;
}

.portal-hero-btns {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
}

.portal-about-section {
  padding-top: 38px;
  padding-bottom: 42px;
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.portal-about-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}

.portal-about-card {
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  padding: 20px;
}

.portal-about-card h3 {
  margin: 6px 0 8px;
  font-size: 16px;
  font-weight: 800;
  color: #0b1628;
}

.portal-about-card p {
  margin: 0;
  font-size: 13px;
  color: #64748b;
  line-height: 1.5;
}

.portal-eyebrow {
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 1.4px;
  color: #b47b16;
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
  background: #0b1628;
  color: #fff;
}

.portal-modal-head h3 {
  color: #fff;
}

.portal-modal-kicker {
  display: block;
  font-size: 10px;
  letter-spacing: 1.2px;
  color: #dfb04f;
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
  color: #0b1628;
}

.portal-step.active span {
  background: #cfa03a;
  color: #fff;
}

.portal-step-line {
  width: 44px;
  height: 2px;
  background: #e2e8f0;
}

.portal-step-line.active {
  background: #cfa03a;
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
  border: 1.5px solid #e2e8f0;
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
  border-color: #cfa03a;
  background: #fffcf4;
  box-shadow: 0 10px 24px rgba(207, 160, 58, 0.16);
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
  background: #0b1628;
  color: #dfb04f;
  display: grid;
  place-items: center;
}

.portal-thumb {
  width: 48px;
  height: 40px;
  border-radius: 8px;
  object-fit: cover;
  border: 1px solid #e2e8f0;
}

.portal-price-pill {
  background: #fef9ec;
  border: 1px solid #f4dea4;
  color: #92600a;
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
  color: #0b1628;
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
  color: #b47b16;
  font-weight: 800;
}

.portal-gallery-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}

.portal-gallery-card {
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  overflow: hidden;
  background: #fff;
  text-align: left;
  padding: 0;
  transition: transform 0.15s, box-shadow 0.15s;
}

.portal-gallery-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 28px rgba(11, 22, 40, 0.14);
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
  color: #0b1628;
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
  color: #0b1628;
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

.portal-selected-bar {
  background: #fef9ec;
  border: 1px solid #f4dea4;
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
  border: 1px solid #e2e8f0;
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
  color: #0b1628;
  padding-bottom: 6px;
  border-bottom: 1px solid #e2e8f0;
}

.portal-subcard label em {
  font-style: normal;
  color: #dc2626;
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
  border: 1px solid #e2e8f0;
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
  background: #0b1628;
  color: #f8fafc;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
}

.portal-footer-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr) auto;
  align-items: center;
  gap: 16px;
  padding-top: 18px;
  padding-bottom: 18px;
}

.portal-feature {
  display: flex;
  align-items: center;
  gap: 10px;
}

.portal-feature span {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: rgba(223, 176, 79, 0.14);
  color: #dfb04f;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}

.portal-feature b {
  display: block;
  font-size: 12px;
}

.portal-feature small {
  color: #94a3b8;
  font-size: 11px;
}

.portal-tagline {
  background: linear-gradient(135deg, #e8be63, #cfa03a);
  color: #0b1628;
  padding: 10px 16px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 800;
  text-align: center;
  line-height: 1.3;
}

@media (max-width: 980px) {
  .portal-about-grid,
  .portal-service-showcase,
  .portal-gallery-grid {
    grid-template-columns: repeat(2, 1fr);
  }
  .portal-footer-grid {
    grid-template-columns: repeat(2, 1fr);
  }
  .portal-tagline {
    grid-column: 1 / -1;
  }
}

@media (max-width: 680px) {
  .portal-links {
    display: none;
  }
  .portal-about-grid,
  .portal-service-showcase,
  .portal-gallery-grid,
  .portal-form-split,
  .portal-confirmed-grid {
    grid-template-columns: 1fr;
  }
  .portal-footer-grid {
    grid-template-columns: 1fr;
  }
}
</style>
