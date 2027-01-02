<script setup lang="ts">
defineProps<{ group: string }>()
</script>

<template>
  <svg aria-hidden="true" viewBox="0 0 44 44">
    <g v-if="group === 'Роллы'">
      <ellipse cx="22" cy="27" rx="18" ry="13" fill="#366e55" />
      <path d="M4 19v8m36-8v8" />
      <ellipse cx="22" cy="19" rx="18" ry="13" fill="#fff5df" />
      <ellipse cx="22" cy="19" rx="10" ry="7" fill="#ff9970" />
      <path d="m18 24 6-10" stroke="#fff5df" />
    </g>
    <g v-if="group === 'Супы'">
      <path d="M4 18q3 21 18 21t18-21" fill="#ffac64" />
      <ellipse cx="22" cy="18" rx="18" ry="7" fill="#ffda91" />
      <path d="M13 18h7m4-3h5m-6 5h4" stroke="#257151" />
      <path d="M14 9q-3-3 0-6m8 6q-3-3 0-6" stroke="#dcfff2" />
    </g>
    <g v-if="group === 'Поке'">
      <path d="M3 19q4 21 19 21t19-21" fill="#a3c4ff" />
      <ellipse cx="22" cy="18" rx="19" ry="9" fill="#fff6e3" />
      <circle cx="14" cy="16" r="7" fill="#8adb82" />
      <rect x="21" y="8" width="12" height="12" rx="3" fill="#ff9168" />
      <path d="m21 19 9-10" stroke="#fff6e3" />
    </g>
  </svg>
</template>
