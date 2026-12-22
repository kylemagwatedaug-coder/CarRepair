import { createRouter, createWebHistory } from 'vue-router'
import { getDashboardPathForRole, useAuthStore } from '@/stores/auth'
import AppShell from '@/layouts/AppShell.vue'
import AdminDashboardView from '@/views/AdminDashboardView.vue'
import BookAppointmentView from '@/views/BookAppointmentView.vue'
import LoginView from '@/views/LoginView.vue'
import MechanicDashboardView from '@/views/MechanicDashboardView.vue'
import MechanicWorkbenchView from '@/views/MechanicWorkbenchView.vue'
import ModuleView from '@/views/ModuleView.vue'
import ReportsView from '@/views/ReportsView.vue'
import RegisterStaffAccountView from '@/views/RegisterStaffAccountView.vue'
import StaffDashboardView from '@/views/StaffDashboardView.vue'
import SystemSettingsView from '@/views/SystemSettingsView.vue'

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
    alias: ['/staff-login', '/admin-login'],
    name: 'login',
    component: LoginView,
    meta: { guest: true, title: 'Staff & Admin Login' },
  },
  {
    path: '/register/staff',
    name: 'register-staff',
    component: RegisterStaffAccountView,
    meta: { guest: true, title: 'Request Staff Account' },
  },
  {
    path: '/workspace',
    component: AppShell,
    meta: { requiresAuth: true },
    children: [
      {
        path: '/dashboard',
        name: 'dashboard',
        component: AdminDashboardView,
        meta: { title: 'Dashboard' },
      },
      {
        path: '/admin/dashboard',
        name: 'admin-dashboard',
        component: AdminDashboardView,
        meta: {
          title: 'Admin Dashboard',
          roles: ['admin', 'manager'],
        },
      },
      {
        path: '/staff/dashboard',
        name: 'staff-dashboard',
        component: StaffDashboardView,
        meta: {
          title: 'Staff & Reception Dashboard',
          roles: ['staff', 'service_advisor', 'cashier'],
        },
      },
      {
        path: '/mechanic/dashboard',
        name: 'mechanic-dashboard',
        component: MechanicDashboardView,
        meta: {
          title: 'Mechanic Dashboard',
          roles: ['mechanic'],
        },
      },
      {
        path: '/mechanic/repairs',
        name: 'mechanic-repairs',
        component: MechanicWorkbenchView,
        meta: {
          title: 'My Repair Orders & Inspections',
          roles: ['mechanic'],
        },
      },
      {
        path: '/employees',
        name: 'employees',
        component: ModuleView,
        meta: {
          title: 'Staff & Account Management',
          key: 'employees',
          roles: ['admin', 'manager'],
          permission: 'can_manage_users',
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
          permission: 'can_view_customers',
        },
      },
      {
        path: '/repairs',
        name: 'repairs',
        component: ModuleView,
        meta: {
          title: 'Appointments & Repair Orders',
          key: 'repairs',
          permission: 'can_manage_repairs',
        },
      },
      {
        path: '/inventory',
        name: 'inventory',
        component: ModuleView,
        meta: {
          title: 'Inventory & Spare Parts',
          key: 'inventory',
          permission: 'can_view_inventory',
        },
      },
      {
        path: '/sales',
        name: 'sales',
        component: ModuleView,
        meta: {
          title: 'Sales & Payment Management',
          key: 'sales',
          roles: ['admin', 'manager', 'cashier', 'service_advisor', 'staff'],
          permission: 'can_process_payments',
        },
      },
      {
        path: '/reports',
        name: 'reports',
        component: ReportsView,
        meta: {
          title: 'Reports & Financial Analytics',
          key: 'reports',
          anyPermissions: ['can_view_financial_reports', 'can_view_repair_reports', 'can_view_inventory_reports'],
        },
      },
      {
        path: '/settings',
        name: 'settings',
        component: SystemSettingsView,
        meta: {
          title: 'System Settings',
          permission: 'can_manage_settings',
        },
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
    return {
      name: 'login',
      query: to.fullPath && to.fullPath !== '/dashboard' ? { redirect: to.fullPath } : undefined,
    }
  }

  if (to.meta.guest && auth.isAuthenticated) {
    return getDashboardPathForRole(auth.user?.role)
  }

  if (to.path === '/dashboard' && auth.isAuthenticated) {
    return getDashboardPathForRole(auth.user?.role)
  }

  // Redirect mechanics navigating to /repairs straight to their dedicated workbench
  if (to.path === '/repairs' && auth.user?.role === 'mechanic') {
    return '/mechanic/repairs'
  }

  if (to.meta.roles && auth.isAuthenticated && !to.meta.roles.includes(auth.user?.role)) {
    return getDashboardPathForRole(auth.user?.role)
  }

  if (to.meta.permission && auth.isAuthenticated && !auth.permissions?.[to.meta.permission]) {
    return getDashboardPathForRole(auth.user?.role)
  }

  if (to.meta.anyPermissions && auth.isAuthenticated && !to.meta.anyPermissions.some((permission) => auth.permissions?.[permission])) {
    return getDashboardPathForRole(auth.user?.role)
  }

  if (to.meta.roles && auth.user?.role && !to.meta.roles.includes(auth.user.role)) {
    return { name: 'dashboard' }
  }

  return true
})

router.afterEach((to) => {
  document.title = to.meta?.title ? `${to.meta.title} — Pitstop Auto Hub` : 'Pitstop Auto Hub'
})

export default router
