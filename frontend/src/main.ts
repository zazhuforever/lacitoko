import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import { router } from './router'
import { setUnauthorizedHandler } from './api'
import { useAuth } from './stores/auth'
import { setupPwa } from './pwa'
import '@fontsource/nunito/400.css'
import '@fontsource/nunito/600.css'
import '@fontsource/nunito/700.css'
import '@fontsource/baloo-2/600.css'
import '@fontsource/baloo-2/700.css'
import '@fontsource/baloo-2/800.css'
import './style.css'

const app = createApp(App)
const pinia = createPinia()
app.use(pinia).use(router)
setUnauthorizedHandler(() => {
  useAuth().user = null
  router.push('/login')
})
setupPwa()
app.mount('#app')
