<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { CheckCircle2, CircleAlert, Info, X } from 'lucide-vue-next'

const items = ref([])
const timers = new Map()

function dismiss(id) {
  const timer = timers.get(id)
  if (timer) clearTimeout(timer)
  timers.delete(id)
  items.value = items.value.filter((item) => item.id !== id)
}

function addToast(event) {
  const payload = event.detail || {}
  const id = `${Date.now()}-${Math.random()}`
  items.value.push({ id, type: payload.type || 'success', message: String(payload.message || '') })
  timers.set(id, setTimeout(() => dismiss(id), payload.duration || 4200))
}

onMounted(() => window.addEventListener('pitstop:toast', addToast))
onBeforeUnmount(() => {
  window.removeEventListener('pitstop:toast', addToast)
  timers.forEach(clearTimeout)
})
</script>

<template>
  <div class="toast-stack" aria-live="polite" aria-relevant="additions text">
    <TransitionGroup name="toast">
      <article v-for="item in items" :key="item.id" class="toast-item" :class="item.type" role="status">
        <CheckCircle2 v-if="item.type === 'success'" class="toast-icon" />
        <CircleAlert v-else-if="item.type === 'error'" class="toast-icon" />
        <Info v-else class="toast-icon" />
        <span>{{ item.message }}</span>
        <button type="button" aria-label="Dismiss notification" @click="dismiss(item.id)"><X /></button>
      </article>
    </TransitionGroup>
  </div>
</template>
