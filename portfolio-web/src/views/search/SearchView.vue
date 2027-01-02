<script setup lang="ts">
import { watch, useTemplateRef } from 'vue'
import useSearch from '@/repositories/search/useSearch'
import MenuIcon from '@/components/search/MenuIcon.vue'
import HighlightedText from '@/components/search/HighlightedText.vue'
import { useFirstView } from '@/composables/useFirstView'
const {
  menu,
  hits,
  query,
  category,
  price,
  min,
  max,
  groups,
  found,
  near,
  answer,
  payload,
  retry,
  openMenu,
  search,
} = useSearch()
useFirstView(openMenu)
const field = useTemplateRef('field'),
  list = useTemplateRef('list')
watch(
  hits,
  () => {
    if (list.value) list.value.scrollTop = 0
  },
  { flush: 'post' },
)
const samples = ['филаделфия', 'дель', 'фия', 'лайт дель', 'лосось', 'тофу']
function sample(text: string) {
  query.value = text
  search()
}
function clear() {
  query.value = category.value = ''
  if (menu.value.length) price.value = max.value
  search()
  field.value?.focus()
}
</script>

<template>
  <section id="search-panel" aria-label="Поиск по меню" ref="panel">
    <h2>Найти блюдо по памяти<span>.</span></h2>
    <p class="introtext">
      Помните только часть названия? Попробуйте «дель» или «фия». Можно также искать по ингредиентам и
      ограничить цену. Обычные совпадения идут первыми, найденные по фрагменту — после них.
    </p>
    <p class="links"><a href="/search/doc">OpenAPI поиска ↗</a></p>
    <div class="lab">
      <div class="floor">
        <div class="paneltitle">
          Поиск по меню <span id="size">{{ menu.length ? menu.length + ' блюд' : '' }}</span>
        </div>
        <div class="field">
          <label for="query">Блюдо или ингредиент</label
          ><span id="found-near" aria-hidden="true">{{ near }}</span>
        </div>
        <div class="query">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="10" cy="10" r="7" />
            <path d="m15 15 6 6" />
          </svg>
          <input
            type="search"
            maxlength="80"
            id="query"
            placeholder="Например, авокадо"
            v-model="query"
            @input="search"
            ref="field"
            autocomplete="off"
          />
        </div>
        <div class="samples" role="group" aria-label="Примеры запросов">
          <button v-for="text in samples" :key="text" @click="sample(text)">{{ text }}</button>
        </div>
        <div class="filters">
          <label
            >Категория<select id="category" v-model="category" @change="search" :disabled="!menu.length">
              <option value="">Все блюда</option>
              <option v-for="group in groups" :key="group">{{ group }}</option>
            </select></label
          >
          <label
            >Цена до <output id="amount" for="price">{{ menu.length ? price + ' ₽' : '' }}</output><input
              type="range"
              id="price"
              step="10"
              v-model.number="price"
              @input="search"
              :disabled="!menu.length"
              :min="menu.length ? min : undefined"
              :max="menu.length ? max : undefined"
          /></label>
        </div>
        <button class="clear" id="clear" @click="clear">Сбросить фильтры и запрос ↺</button>
      </div>
      <div class="trace">
        <div class="paneltitle">Результаты <span id="search-mode">Search API · Meilisearch</span></div>
        <p class="meta" id="found" role="status">{{ found }}</p>
        <ul id="hits" ref="list" tabindex="0" aria-label="Найденные блюда">
          <li v-for="(item, i) in hits" :key="i">
            <MenuIcon :group="item.group" />
            <div>
              <strong><HighlightedText :text="item.markedName" /></strong
              ><small><HighlightedText :text="item.markedItems" /></small>
            </div>
            <b>{{ item.price }} ₽</b>
          </li>
        </ul>
        <button
          type="button"
          class="button"
          id="search-retry"
          :hidden="!retry"
          @click="menu.length ? search() : openMenu()"
        >
          Повторить
        </button>
      </div>
    </div>
    <details class="logic exchange">
      <summary>Запрос и ответ</summary>
      <pre
        tabindex="0"
        role="region"
        aria-label="Параметры запроса"
      ><code id="payload">{{payload}}</code></pre>
      <pre tabindex="0" role="region" aria-label="Ответ сервиса"><code id="answer">{{answer}}</code></pre>
    </details>
    <details class="logic">
      <summary>Как устроен поиск?</summary>
      <p>
        Введите «филаделфия» без мягкого знака, затем «дель» или «фия». Все три запроса найдут оба ролла.
        Запрос «лайт дель» оставит только «Филадельфию лайт».
      </p>
      <p id="search-note">
        Meilisearch ищет слова по началу, поэтому «дель» внутри «Филадельфии» сам не найдёт. Эту возможность
        добавляет Search API. Сначала идут совпадения по названию и ингредиентам с учётом опечаток. Затем
        сервис по очереди ищет каждое слово от трёх символов внутри слов названия. Для этого при индексации в
        Meilisearch сохраняются окончания слов.
      </p>
    </details>
  </section>
</template>
