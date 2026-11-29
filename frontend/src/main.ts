import { createApp } from 'vue'
import { createPinia } from 'pinia'
import '@fontsource/vazirmatn/400.css'
import '@fontsource/vazirmatn/500.css'
import '@fontsource/vazirmatn/600.css'
import '@fontsource/vazirmatn/700.css'
import './style.css'
import App from './App.vue'
import { i18n } from './i18n'
import { router } from './router'
import { configureApiAuth, AUTH_TOKEN_KEY } from './services/api'
import { useAuthStore } from './stores/auth'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)

const authStore = useAuthStore(pinia)

configureApiAuth({
  getToken: () => authStore.token,
  onUnauthorized: (failedToken) => {
    if (!authStore.token || (failedToken !== null && failedToken !== authStore.token)) {
      return
    }

    authStore.clearAuth()

    if (router.currentRoute.value.meta.requiresAuth) {
      const fullPath = router.currentRoute.value.fullPath
      void router.replace({
        name: 'login',
        query: fullPath && fullPath !== '/' ? { redirect: fullPath } : undefined,
      })
    }
  },
})

app.use(router)
app.use(i18n)

window.addEventListener('storage', (event: StorageEvent) => {
  if (event.key !== AUTH_TOKEN_KEY) {
    return
  }

  authStore.syncFromStorage(event.newValue)

  if (!event.newValue && router.currentRoute.value.meta.requiresAuth) {
    const fullPath = router.currentRoute.value.fullPath
    void router.replace({
      name: 'login',
      query: fullPath && fullPath !== '/' ? { redirect: fullPath } : undefined,
    })
  }
})

app.mount('#app')
