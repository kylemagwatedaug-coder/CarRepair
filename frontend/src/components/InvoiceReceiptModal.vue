<script setup>
import { computed, ref, watch } from 'vue'
import { Printer, X } from 'lucide-vue-next'
import api, { formatApiError } from '@/services/api'
import { formatCurrency, formatDate } from '@/config/modules'

const props = defineProps({
  invoiceId: {
    type: Number,
    default: null,
  },
})

const emit = defineEmits(['close'])

const loading = ref(false)
const error = ref('')
const invoice = ref(null)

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
  try {
    const { data } = await api.get(`/invoices/${props.invoiceId}`)
    invoice.value = data
  } catch (err) {
    error.value = formatApiError(err, 'Unable to load invoice receipt.')
  } finally {
    loading.value = false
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
          <button type="button" class="primary" :disabled="!invoice" @click="printReceipt">
            <Printer /> Print Receipt
          </button>
          <button type="button" class="icon-btn" @click="emit('close')">
            <X class="w-4 h-4" />
          </button>
        </div>
      </div>

      <div class="modal-body">
        <div v-if="error" class="alert-banner">{{ error }}</div>
        <div v-if="loading" class="empty">Loading invoice...</div>

        <div v-else-if="invoice" class="receipt-sheet">
          <div class="receipt-header">
            <div>
              <h2 class="m-0 text-lg font-bold">CARREPAIR WORKSHOP</h2>
              <small class="text-slate-500">Official Service Invoice & Payment Receipt</small>
            </div>
            <div class="text-right">
              <div><b>INV-{{ String(invoice.id).padStart(4, '0') }}</b></div>
              <small>Issued: {{ formatDate(invoice.issued_at) }}</small><br />
              <span class="badge">{{ invoice.status }}</span>
            </div>
          </div>

          <div class="receipt-meta">
            <div>
              <small>CUSTOMER</small>
              <div><b>{{ invoice.repair_order?.customer?.full_name || '—' }}</b></div>
              <div>{{ invoice.repair_order?.customer?.phone || '' }}</div>
            </div>
            <div>
              <small>VEHICLE / REPAIR ORDER</small>
              <div>
                <b>RO-{{ String(invoice.repair_order_id).padStart(4, '0') }}</b> ·
                {{ invoice.repair_order?.vehicle?.plate_no || '—' }}
              </div>
              <div>
                {{ invoice.repair_order?.vehicle?.make }} {{ invoice.repair_order?.vehicle?.model }}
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
        </div>
      </div>
    </div>
  </div>
</template>
