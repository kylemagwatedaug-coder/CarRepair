<script setup>
defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: 'Please confirm' },
  message: { type: String, default: 'Are you sure you want to continue?' },
  detail: { type: String, default: '' },
  confirmLabel: { type: String, default: 'Confirm' },
  busy: { type: Boolean, default: false },
  danger: { type: Boolean, default: false },
})

const emit = defineEmits(['confirm', 'cancel'])
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="confirm-overlay" @click.self="!busy && emit('cancel')">
      <section
        class="confirm-dialog"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="confirm-title"
        aria-describedby="confirm-message"
      >
        <div class="confirm-icon" :class="{ danger }">{{ danger ? '!' : '?' }}</div>
        <div class="confirm-copy">
          <h2 id="confirm-title">{{ title }}</h2>
          <p id="confirm-message">{{ message }}</p>
          <p v-if="detail" class="confirm-detail">{{ detail }}</p>
        </div>
        <div class="confirm-actions">
          <button type="button" class="confirm-cancel" :disabled="busy" @click="emit('cancel')">Cancel</button>
          <button type="button" class="confirm-submit" :class="{ danger }" :disabled="busy" @click="emit('confirm')">
            <span v-if="busy" class="button-spinner" aria-hidden="true"></span>
            {{ busy ? 'Working…' : confirmLabel }}
          </button>
        </div>
      </section>
    </div>
  </Teleport>
</template>
