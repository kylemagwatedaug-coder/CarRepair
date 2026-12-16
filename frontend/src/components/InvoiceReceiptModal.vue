<script setup>
import { computed, ref, watch } from 'vue'
import { Printer, Send, Wrench, X } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { formatCurrency, formatDate, formatInvoiceStatus } from '@/config/modules'

const props = defineProps({
  invoiceId: {
    type: Number,
    default: null,
  },
})

const emit = defineEmits(['close'])
const auth = useAuthStore()

const loading = ref(false)
const sendingEmail = ref(false)
const error = ref('')
const emailNotice = ref(null)
const invoice = ref(null)

const canEmailReceipt = computed(() =>
  ['admin', 'manager', 'cashier', 'service_advisor'].includes(auth.user?.role)
)

const netPaid = computed(() => {
  if (!invoice.value?.payments) return 0
  return invoice.value.payments.reduce((sum, p) => {
    if (p.reversal) return sum
    return sum + Number(p.amount || 0)
  }, 0)
})

const balance = computed(() => Math.max(0, Number(invoice.value?.total || 0) - netPaid.value))

async function loadInvoice() {
  if (!props.invoiceId) return
  loading.value = true
  error.value = ''
  emailNotice.value = null
  try {
    const { data } = await api.get(`/invoices/${props.invoiceId}`)
    invoice.value = data
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load invoice receipt.')
  } finally {
    loading.value = false
  }
}

async function emailReceipt() {
  if (!invoice.value) return
  sendingEmail.value = true
  emailNotice.value = null
  try {
    const { data } = await api.post(`/invoices/${invoice.value.id}/email`)
    const email = data.email || {}
    if (email.status === 'sent' || email.status === 'queued') {
      emailNotice.value = {
        type: 'success',
        text: `Official receipt ${email.status === 'queued' ? 'queued for' : 'sent to'} ${email.recipient}.`,
      }
    } else if (email.status === 'logged') {
      emailNotice.value = {
        type: 'info',
        text: `Receipt saved to workshop log for ${email.recipient} (live email sending is currently off).`,
      }
    } else {
      emailNotice.value = {
        type: 'error',
        text: email.error || 'Unable to send email receipt.',
      }
    }
  } catch (err) {
    emailNotice.value = {
      type: 'error',
      text: formatApiError(err, 'Unable to send email receipt.'),
    }
  } finally {
    sendingEmail.value = false
  }
}

function printReceipt() {
  window.print()
}

watch(
  () => props.invoiceId,
  (val) => {
    if (val) loadInvoice()
  },
  { immediate: true }
)
</script>

<template>
  <div v-if="invoiceId" class="modal-backdrop print-root" @click.self="emit('close')">
    <div class="modal-card modal-wide receipt-card">
      <div class="modal-head no-print">
        <h3>Printable Invoice Receipt</h3>
        <div class="row-actions">
          <button
            v-if="canEmailReceipt"
            type="button"
            class="outline"
            :disabled="!invoice || sendingEmail || !invoice.repair_order?.customer?.email"
            :title="
              invoice?.repair_order?.customer?.email
                ? `Email receipt to ${invoice.repair_order.customer.email}`
                : 'Customer has no email address on file'
            "
            @click="emailReceipt"
          >
            <Send class="w-3.5 h-3.5" />
            {{ sendingEmail ? 'Sending...' : 'Email Receipt' }}
          </button>
          <button type="button" class="primary" :disabled="!invoice" @click="printReceipt">
            <Printer /> Print Receipt
          </button>
          <button type="button" class="icon-btn" @click="emit('close')">
            <X class="w-4 h-4" />
          </button>
        </div>
      </div>

      <div class="modal-body">
        <div v-if="error" class="alert-banner no-print">{{ error }}</div>
        <div
          v-if="emailNotice"
          class="no-print rounded-xl border px-3 py-2 text-xs flex items-center justify-between gap-2"
          :class="
            emailNotice.type === 'success'
              ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
              : emailNotice.type === 'info'
                ? 'border-sky-200 bg-sky-50 text-sky-900'
                : 'border-rose-200 bg-rose-50 text-rose-800'
          "
        >
          <span>{{ emailNotice.text }}</span>
          <button type="button" class="icon-btn" @click="emailNotice = null">
            <X class="w-3.5 h-3.5" />
          </button>
        </div>
        <div v-if="loading" class="empty">Loading invoice...</div>

        <div v-else-if="invoice" class="receipt-sheet">
          <div class="receipt-header">
            <div class="flex items-start gap-3">
              <div class="w-9 h-9 rounded-lg bg-slate-900 text-rose-500 grid place-items-center shrink-0">
                <Wrench class="w-4 h-4" />
              </div>
              <div>
                <h2 class="m-0 text-base font-extrabold tracking-tight text-slate-900">
                  CARREPAIR AUTO SERVICE CENTER
                </h2>
                <small class="block text-slate-500">Official Service Invoice &amp; Payment Receipt</small>
                <small class="block text-[11px] text-slate-400">Mon–Sat · 8:00 AM – 5:30 PM</small>
              </div>
            </div>
            <div class="text-right">
              <div class="text-sm font-extrabold">INV-{{ String(invoice.id).padStart(4, '0') }}</div>
              <small class="block text-slate-500">Issued: {{ formatDate(invoice.issued_at) }}</small>
              <span class="badge mt-1 inline-block">{{ formatInvoiceStatus(invoice.status) }}</span>
            </div>
          </div>

          <div class="receipt-meta">
            <div>
              <small class="block font-bold text-slate-400">CUSTOMER</small>
              <div><b>{{ invoice.repair_order?.customer?.full_name || '—' }}</b></div>
              <div v-if="invoice.repair_order?.customer?.phone" class="text-slate-600">
                {{ invoice.repair_order.customer.phone }}
              </div>
              <div v-if="invoice.repair_order?.customer?.email" class="text-slate-500">
                {{ invoice.repair_order.customer.email }}
              </div>
            </div>
            <div>
              <small class="block font-bold text-slate-400">VEHICLE &amp; JOB ORDER</small>
              <div>
                <b>RO-{{ String(invoice.repair_order_id).padStart(4, '0') }}</b> ·
                {{ invoice.repair_order?.vehicle?.plate_no || '—' }}
              </div>
              <div class="text-slate-600">
                {{ invoice.repair_order?.vehicle?.make }} {{ invoice.repair_order?.vehicle?.model }}
              </div>
            </div>
            <div>
              <small class="block font-bold text-slate-400">ASSIGNED MECHANIC</small>
              <div><b>{{ invoice.repair_order?.mechanic?.full_name || 'Workshop Team' }}</b></div>
              <div v-if="invoice.repair_order?.mechanic?.position" class="text-slate-500">
                {{ invoice.repair_order.mechanic.position }}
              </div>
            </div>
          </div>

          <table>
            <thead>
              <tr>
                <th>ITEM / DESCRIPTION</th>
                <th>TYPE</th>
                <th>QTY / HRS</th>
                <th>AMOUNT</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="svc in invoice.repair_order?.services || []" :key="`s-${svc.id}`">
                <td><b>{{ svc.name }}</b></td>
                <td>Service</td>
                <td>{{ svc.pivot?.hours_billed }} hrs</td>
                <td>{{ formatCurrency(svc.pivot?.price) }}</td>
              </tr>
              <tr v-for="part in invoice.repair_order?.parts || []" :key="`p-${part.id}`">
                <td><b>{{ part.name }}</b> <small>{{ part.sku }}</small></td>
                <td>Part</td>
                <td>{{ part.pivot?.quantity }}</td>
                <td>{{ formatCurrency(Number(part.pivot?.quantity || 0) * Number(part.pivot?.unit_price || 0)) }}</td>
              </tr>
              <tr
                v-if="
                  !(invoice.repair_order?.services || []).length &&
                  !(invoice.repair_order?.parts || []).length
                "
              >
                <td colspan="3">Workshop labor & parts subtotal</td>
                <td>{{ formatCurrency(invoice.subtotal) }}</td>
              </tr>
            </tbody>
          </table>

          <div class="receipt-totals">
            <div><span>Subtotal</span><b>{{ formatCurrency(invoice.subtotal) }}</b></div>
            <div><span>Tax</span><b>{{ formatCurrency(invoice.tax) }}</b></div>
            <div class="grand"><span>Total</span><b>{{ formatCurrency(invoice.total) }}</b></div>
            <div><span>Total Paid</span><b>{{ formatCurrency(netPaid) }}</b></div>
            <div><span>Balance Due</span><b>{{ formatCurrency(balance) }}</b></div>
          </div>

          <div v-if="(invoice.payments || []).length" class="mt-4">
            <small class="font-bold text-slate-500">PAYMENT HISTORY</small>
            <table class="mt-1">
              <thead>
                <tr>
                  <th>DATE</th>
                  <th>METHOD</th>
                  <th>REFERENCE</th>
                  <th>AMOUNT</th>
                  <th>STATUS</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="pay in invoice.payments" :key="pay.id">
                  <td>{{ formatDate(pay.paid_at) }}</td>
                  <td>{{ pay.method }}</td>
                  <td>{{ pay.reference_no || '—' }}</td>
                  <td>{{ formatCurrency(pay.amount) }}</td>
                  <td>
                    <span class="badge" :class="pay.reversal ? 'muted' : 'good'">
                      {{ pay.reversal ? `Reversed (${pay.reversal.reason})` : 'Recorded' }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-6 grid grid-cols-2 gap-8 pt-6 border-t border-slate-200 text-xs text-slate-600">
            <div>
              <div class="h-8 border-b border-slate-300" />
              <div class="mt-1.5 font-semibold text-slate-700">Prepared by / Cashier</div>
              <div class="text-[11px] text-slate-400">{{ auth.user?.name || 'Workshop Staff' }}</div>
            </div>
            <div>
              <div class="h-8 border-b border-slate-300" />
              <div class="mt-1.5 font-semibold text-slate-700">Customer Signature / Received by</div>
              <div class="text-[11px] text-slate-400">
                {{ invoice.repair_order?.customer?.full_name || 'Customer' }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
