<script setup lang="ts">
import { computed } from 'vue'
const props = defineProps<{ text: string }>()
// Только парные метки подсветки получают разметку. Остальной текст из индекса Vue экранирует.
const parts = computed(() => props.text.split(/<mark>(.*?)<\/mark>/gu))
</script>
<template>
  <template v-for="(part, i) in parts" :key="i"
    ><mark v-if="i % 2">{{ part }}</mark
    ><template v-else>{{ part }}</template></template
  >
</template>
