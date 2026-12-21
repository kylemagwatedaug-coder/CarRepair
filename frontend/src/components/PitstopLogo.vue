<script setup>
defineProps({
  theme: {
    type: String,
    default: 'dark', // 'dark' (white Pit) | 'light' (navy Pit)
  },
  size: {
    type: String,
    default: 'md', // 'sm' | 'md' | 'lg'
  },
  iconOnly: {
    type: Boolean,
    default: false,
  },
})
</script>

<template>
  <span class="pitstop-brand" :class="[`theme-${theme}`, `size-${size}`]">
    <span class="pitstop-icon-wrap" aria-hidden="true">
      <svg viewBox="0 0 48 48" fill="none" class="pitstop-icon-svg">
        <rect width="48" height="48" rx="12" fill="#EF633B" />
        <circle cx="24" cy="24" r="15.8" stroke="#FFFFFF" stroke-opacity="0.48" stroke-width="1" />
        <circle cx="24" cy="24" r="12.2" stroke="#FFFFFF" stroke-width="3.4" />
        <circle cx="24" cy="24" r="8.2" stroke="#FFFFFF" stroke-opacity="0.48" stroke-width="1" />
        <circle cx="24" cy="19.5" r="1.85" fill="#FFFFFF" />
        <circle cx="28.28" cy="22.61" r="1.85" fill="#FFFFFF" />
        <circle cx="26.65" cy="27.64" r="1.85" fill="#FFFFFF" />
        <circle cx="21.35" cy="27.64" r="1.85" fill="#FFFFFF" />
        <circle cx="19.72" cy="22.61" r="1.85" fill="#FFFFFF" />
      </svg>
    </span>

    <span v-if="!iconOnly" class="pitstop-text">
      <span class="pitstop-word">
        <span class="pit-part">Pit</span><span class="stop-part">stop</span>
      </span>
      <span class="pitstop-sub">AUTO HUB</span>
    </span>
  </span>
</template>

<style scoped>
.pitstop-brand {
  display: inline-flex;
  align-items: center;
  gap: 11px;
  line-height: 1;
  user-select: none;
}

.pitstop-icon-wrap {
  display: inline-grid;
  place-items: center;
  flex-shrink: 0;
  border-radius: 10px;
  box-shadow: 0 6px 15px rgba(239, 99, 59, 0.34);
  transition: transform 0.18s ease, box-shadow 0.18s ease;
}

.pitstop-icon-svg {
  display: block;
  width: 100%;
  height: 100%;
}

.size-sm {
  gap: 10px;
}

.size-sm .pitstop-icon-wrap {
  width: 36px;
  height: 36px;
  border-radius: 9px;
}

.size-md .pitstop-icon-wrap {
  width: 40px;
  height: 40px;
  border-radius: 10px;
}

.size-lg .pitstop-icon-wrap {
  width: 44px;
  height: 44px;
  border-radius: 11px;
}

.pitstop-text {
  display: flex;
  flex-direction: column;
  justify-content: center;
}

.pitstop-word {
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: 1.05;
}

.size-sm .pitstop-word {
  font-size: 18px;
}

.size-md .pitstop-word {
  font-size: 20px;
}

.size-lg .pitstop-word {
  font-size: 22px;
}

.theme-dark .pit-part {
  color: #ffffff;
  transition: color 0.18s ease;
}

.theme-light .pit-part {
  color: #111827;
  transition: color 0.18s ease;
}

.stop-part {
  color: #ef633b;
}

.pitstop-sub {
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.32em;
  margin-top: 4px;
  padding-left: 1px;
}

.size-sm .pitstop-sub {
  font-size: 7.5px;
}

.size-md .pitstop-sub {
  font-size: 8.5px;
}

.size-lg .pitstop-sub {
  font-size: 9px;
}

.theme-dark .pitstop-sub {
  color: #8e9bae;
}

.theme-light .pitstop-sub {
  color: #64748b;
}
</style>
