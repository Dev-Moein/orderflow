import { defineComponent } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { getSafeRedirectPath } from '../utils/authForm'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    guestOnly?: boolean
  }
}

const EmptyRoot = defineComponent({
  name: 'EmptyRoot',
  render: () => null,
})

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      name: 'home',
      component: EmptyRoot,
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('../views/RegisterView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: () => import('../views/DashboardView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/orders',
      name: 'orders',
      component: () => import('../views/OrdersListView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/orders/new',
      name: 'orders-create',
      component: () => import('../views/OrderCreateView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/orders/:id',
      name: 'orders-show',
      component: () => import('../views/OrderDetailView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/customers',
      name: 'customers',
      component: () => import('../views/CustomersListView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/customers/new',
      name: 'customers-create',
      component: () => import('../views/CustomerCreateView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/customers/:id',
      name: 'customers-show',
      component: () => import('../views/CustomerDetailsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/customers/:id/edit',
      name: 'customers-edit',
      component: () => import('../views/CustomerEditView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/products',
      name: 'products',
      component: () => import('../views/ProductsListView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/products/new',
      name: 'products-create',
      component: () => import('../views/ProductCreateView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/products/:id',
      name: 'products-show',
      component: () => import('../views/ProductDetailsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/products/:id/edit',
      name: 'products-edit',
      component: () => import('../views/ProductEditView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/shop',
      name: 'shop-settings',
      component: () => import('../views/ShopSettingsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/track/:token',
      name: 'public-order-track',
      component: () => import('../views/PublicOrderTrackView.vue'),
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('../views/NotFoundView.vue'),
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
    if (authStore.isAuthenticated || (authStore.token && authStore.sessionError)) {
      return { name: 'dashboard' }
    }
    return { name: 'login' }
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    if (authStore.token && authStore.sessionError) {
      return true
    }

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
