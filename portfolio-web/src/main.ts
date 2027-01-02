import { createApp, createSSRApp } from 'vue'
import App from './App.vue'
const create = import.meta.env.DEV ? createApp : createSSRApp
create(App).mount('#app')
