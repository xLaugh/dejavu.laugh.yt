import { createApp } from 'vue'
import App from './App.vue'
import './style.css'

// On arrive toujours sur le profil, même après un rechargement en bas de page.
history.scrollRestoration = 'manual'

createApp(App).mount('#app')
