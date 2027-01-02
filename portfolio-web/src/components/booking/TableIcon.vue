<script setup lang="ts">
import { computed } from 'vue'
const props = defineProps<{ table: number }>()
const seats = computed(() => (props.table === 1 ? 2 : props.table === 2 ? 4 : 6))
</script>
<template>
  <svg viewBox="-39 -39 78 78" aria-hidden="true">
    <rect
      v-for="i in seats"
      :key="i"
      x="-9"
      y="-35"
      width="18"
      height="9"
      rx="4"
      fill="currentColor"
      :transform="'rotate(' + ((i - 1) * 360) / seats + ')'"
    />
    <circle r="22" />
    <text y="6" fill="currentColor" stroke="none" text-anchor="middle" font-size="18">{{ table }}</text>
  </svg>
</template>
