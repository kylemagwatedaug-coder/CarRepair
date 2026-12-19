import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AppShell from '@/layouts/AppShell.vue'
import BookAppointmentView from '@/views/BookAppointmentView.vue'
import DashboardView from '@/views/DashboardView.vue'
import LoginView from '@/views/LoginView.vue'
import ModuleView from '@/views/ModuleView.vue'
import ReportsView from '@/views/ReportsView.vue'

const routes = [
  {
    path: '/',
    name: 'home',
    component: BookAppointmentView,
    meta: { public: true, title: 'Book an Appointment' },
  },
  {
    path: '/book',
    redirect: '/',
  },
  {
    path: '/login',
    alias: ['/staff', '/admin'],
    name: 'login',
    component: LoginView,
    meta: { guest: true, title: 'Staff Sign In' },
  },
  {
    path: '/dashboard',
    component: AppShell,
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'dashboard',
        component: DashboardView,
        meta: { title: 'Dashboard' },
      },
      {
        path: '/employees',
        name: 'employees',
        component: ModuleView,
        meta: {
          title: 'Staff & Account Management',
          key: 'employees',
          roles: ['admin', 'manager'],
        },
      },
      {
        path: '/customers',
        name: 'customers',
        component: ModuleView,
        meta: {
          title: 'Customer & Vehicle Management',
          key: 'customers',
          roles: ['admin', 'manager', 'service_advisor', 'staff'],
        },
      },
      {
        path: '/repairs',
        name: 'repairs',
        component: ModuleView,
        meta: { title: 'Repair & Service Management', key: 'repairs' },
      },
      {
        path: '/inventory',
        name: 'inventory',
        component: ModuleView,
        meta: { title: 'Inventory & Spare Parts Management', key: 'inventory' },
      },
      {
        path: '/sales',
        name: 'sales',
        component: ModuleView,
        meta: {
          title: 'Sales & Payment Management',
          key: 'sales',
          roles: ['admin', 'manager', 'cashier', 'service_advisor'],
        },
      },
      {
        path: '/reports',
        name: 'reports',
        component: ReportsView,
        meta: { title: 'Reports & Analytics', key: 'reports' },
      },
    ],
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (auth.token && !auth.user) {
    await auth.fetchMe()
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login' }
  }

  if (to.meta.guest && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }

  if (to.meta.roles && auth.user?.role && !to.meta.roles.includes(auth.user.role)) {
    return { name: 'dashboard' }
  }

  return true
})

export default router
