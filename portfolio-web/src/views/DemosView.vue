<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, useTemplateRef } from 'vue'
import BookingView from './booking/BookingView.vue'
import SearchView from './search/SearchView.vue'
import EventsView from './events/EventsView.vue'
const demos = { demo: 'Бронирование', search: 'Поиск', events: 'RabbitMQ' }
const active = ref('demo')
const tabs = useTemplateRef('tabs')
function choose(id: string) {
  if (location.hash !== '#' + id) return
  active.value = id
  nextTick(() => tabs.value?.scrollIntoView())
}
function syncHash() {
  const id = location.hash.slice(1)
  if (Object.hasOwn(demos, id)) choose(id)
}
onMounted(() => {
  syncHash()
  window.addEventListener('hashchange', syncHash)
})
onUnmounted(() => window.removeEventListener('hashchange', syncHash))
</script>

<template>
  <section id="demo" class="dark">
    <div class="wrap section">
      <div class="eyebrow">02 / Интерактивные демо</div>
      <p class="introtext">
        Все три примера разработаны специально для портфолио. Ресторан, меню и заказы вымышлены.
      </p>
      <nav ref="tabs" class="switcher" aria-label="Выбор демо">
        <a
          v-for="(label, id) in demos"
          :key="id"
          :href="'#' + id"
          :aria-current="id === active ? 'true' : undefined"
          @click="choose(id)"
          >{{ label }}</a
        >
      </nav>
      <BookingView :hidden="active !== 'demo'" />
      <SearchView :hidden="active !== 'search'" />
      <EventsView :hidden="active !== 'events'" />
    </div>
  </section>
</template>
