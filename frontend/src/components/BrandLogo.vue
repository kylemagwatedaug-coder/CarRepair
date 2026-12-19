<script setup>
defineProps({
  size: {
    type: [Number, String],
    default: 36,
  },
})
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 40 40"
    fill="none"
    xmlns="http://www.w3.org/2000/svg"
    class="shrink-0 block"
    aria-hidden="true"
  >
    <defs>
      <linearGradient id="carrepair-badge-grad" x1="4" y1="2" x2="36" y2="38" gradientUnits="userSpaceOnUse">
        <stop offset="0%" stop-color="#f25944" />
        <stop offset="100%" stop-color="#cc321e" />
      </linearGradient>
    </defs>

    <!-- Primary Brand Tile -->
    <rect x="2" y="2" width="36" height="36" rx="10" fill="url(#carrepair-badge-grad)" />
    <rect
      x="2.6"
      y="2.6"
      width="34.8"
      height="34.8"
      rx="9.4"
      stroke="rgba(255,255,255,0.22)"
      stroke-width="1.2"
    />

    <!-- Sleek Vehicle Silhouette -->
    <path
      d="M9.6 22.8L12.1 16.5C12.6 15.3 13.7 14.5 15 14.5H22.2C23.5 14.5 24.6 15.3 25.1 16.5L27.6 22.8"
      stroke="#FFFFFF"
      stroke-width="2.1"
      stroke-linecap="round"
      stroke-linejoin="round"
    />
    <path
      d="M7.6 22.8H29.6C30.4 22.8 31 23.4 31 24.2V27.6C31 28.2 30.5 28.7 29.9 28.7H27.7V30.1C27.7 30.8 27.1 31.3 26.4 31.3H24.9C24.2 31.3 23.6 30.8 23.6 30.1V28.7H13.6V30.1C13.6 30.8 13 31.3 12.3 31.3H10.8C10.1 31.3 9.5 30.8 9.5 30.1V28.7H7.3C6.7 28.7 6.2 28.2 6.2 27.6V24.2C6.2 23.4 6.8 22.8 7.6 22.8Z"
      fill="#FFFFFF"
    />
    <circle cx="10.4" cy="25.7" r="1.4" fill="#111827" />
    <circle cx="26.8" cy="25.7" r="1.4" fill="#111827" />
    <rect x="14.9" y="24.9" width="7.4" height="1.7" rx="0.85" fill="#111827" />

    <!-- Precision Repair Wrench Crest -->
    <circle cx="29.6" cy="10.4" r="7.2" fill="#111827" stroke="#FFFFFF" stroke-width="1.5" />
    <path
      d="M32.4 7.6C31.5 7.2 30.4 7.4 29.7 8.1C29.1 8.7 28.9 9.5 29.2 10.3L26.7 12.8C26.4 13.1 26.4 13.6 26.7 13.9C27 14.2 27.5 14.2 27.8 13.9L30.3 11.4C31.1 11.7 31.9 11.5 32.5 10.9C33.2 10.2 33.4 9.1 33 8.2L31.4 9.8L30.4 8.8L32.4 7.6Z"
      fill="#FFFFFF"
    />
  </svg>
</template>
