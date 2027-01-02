<script setup lang="ts">
import PortfolioFacts from '@/components/portfolio/PortfolioFacts.vue'
import HeroSection from '@/components/portfolio/HeroSection.vue'
import ProjectsSection from '@/components/portfolio/ProjectsSection.vue'
import AboutSection from '@/components/portfolio/AboutSection.vue'
import ContactsSection from '@/components/portfolio/ContactsSection.vue'
import DemosView from '@/views/DemosView.vue'
</script>

<template>
  <svg class="sprite" width="0" height="0" aria-hidden="true">
    <defs>
      <symbol id="out" viewBox="0 0 24 24"><path d="M5 19 19 5M6 5h13v13" /></symbol>
      <symbol id="forward" viewBox="0 0 24 24"><path d="M3 12h17m-7-7 7 7-7 7" /></symbol>
      <symbol id="play" viewBox="0 0 24 24"><path d="m6 4 14 8-14 8Z" /></symbol>
      <symbol id="mark" viewBox="0 0 56 34">
        <path
          fill="currentColor"
          stroke="none"
          fill-rule="evenodd"
          d="M0 32 15 2h7l11 30h-8l-2-6H11l-3 6Zm14-12h7l-2.8-9Zm12-7a15 15 0 1 1 7 17l-5-13 6 1a7.6 7.6 0 1 0 1-5Z"
        />
      </symbol>
    </defs>
  </svg>
  <a class="skip" href="#work">К проектам</a>
  <header>
    <div class="wrap bar">
      <a class="logo" href="#top" aria-label="На главную, наверх"
        ><svg viewBox="0 0 56 34"><use href="#mark" /></svg><i></i
      ></a>
      <nav aria-label="Разделы">
        <a href="#work">Проекты</a><a href="#demo">Демо</a><a href="#about">Обо мне</a>
      </nav>
      <a href="#contacts" class="contact"
        >GitHub <svg><use href="#out" /></svg
      ></a>
    </div>
  </header>
  <main>
    <HeroSection />
    <PortfolioFacts />
    <ProjectsSection />
    <DemosView />
    <AboutSection />
  </main>
  <ContactsSection />
</template>
