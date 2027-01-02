<script setup lang="ts">
import { computed } from 'vue'
import type { RunHistory } from '@/models/events/Run'
import { describeStep, messageTitle, warnings } from '@/helpers/events'
const props = defineProps<{ history: RunHistory | null }>()
const rows = computed(() => {
  const history = props.history
  if (!history) return []
  let previous = ''
  return history.steps.map((record) => {
    const title = messageTitle(history, record)
    const heading = title === previous ? '' : title
    previous = title
    const [name, text] = describeStep(record)
    return { heading, name, text, at: record.at, warning: warnings.includes(record.step) }
  })
})
</script>

<template>
  <ol id="steps">
    <template v-for="(row, i) in rows" :key="i">
      <li v-if="row.heading" class="message">{{ row.heading }}</li>
      <li>
        <code :class="{ warn: row.warning }">{{ row.name }}</code
        ><span>{{ row.text }}</span
        ><time :datetime="row.at">{{ row.at.slice(11, 23) }}</time>
      </li>
    </template>
  </ol>
</template>
