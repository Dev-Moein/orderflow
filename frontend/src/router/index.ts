import { defineComponent } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    guestOnly?: boolean
  }
}

const EmptyPlaceholder = defineComponent({
  name: 'EmptyPlaceholder',
  render: () => null,
})

function getSafeRedirectPath(fullPath: string): string | undefined {
  if (!fullPath.startsWith('/') || fullPath.startsWith('//')) {
    return undefined
  }

  if (fullPath === '/login' || fullPath === '/register' || fullPath === '/') {
    return undefined
  }

  return fullPath
}

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      name: 'home',
      component: EmptyPlaceholder,
    },
    {
      path: '/login',
      name: 'login',
      component: EmptyPlaceholder,
      meta: { guestOnly: true },
    },
    {
      path: '/register',
      name: 'register',
      component: EmptyPlaceholder,
      meta: { guestOnly: true },
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: EmptyPlaceholder,
      meta: { requiresAuth: true },
    },
  ],
})

router.beforeEach(async (to) => {
  const authStore = useAuthStore()

  if (!authStore.initialized) {
    if (authStore.token) {
      await authStore.fetchUser()
    } else {
      authStore.initialized = true
    }
  }

  if (to.name === 'home') {
    return authStore.isAuthenticated ? { name: 'dashboard' } : { name: 'login' }
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    const redirect = getSafeRedirectPath(to.fullPath)
    return {
      name: 'login',
      query: redirect ? { redirect } : undefined,
    }
  }

  if (to.meta.guestOnly && authStore.isAuthenticated) {
    return { name: 'dashboard' }
  }

  return true
})
