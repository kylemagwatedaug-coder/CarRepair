import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api, { formatApiError } from '@/services/api'

export function getDashboardPathForRole(role) {
  if (['admin', 'manager'].includes(role)) {
    return '/admin/dashboard'
  }
  if (role === 'mechanic') {
    return '/mechanic/dashboard'
  }
  return '/staff/dashboard'
}

export function formatRoleLabel(role) {
  const labels = {
    admin: 'Administrator',
    manager: 'Workshop Manager',
    service_advisor: 'Service Advisor',
    staff: 'Staff / Receptionist',
    cashier: 'Cashier',
    mechanic: 'Mechanic',
  }
  return labels[role] || role || 'Staff'
}

export const useAuthStore = defineStore('auth', () => {
  const storedLocal = localStorage.getItem('auth_token')
  const storedSession = sessionStorage.getItem('auth_token')

  const token = ref(storedLocal || storedSession || '')
  const rememberSession = ref(Boolean(storedLocal) || localStorage.getItem('remember_me') === '1')
  const user = ref(null)
  const permissions = ref({
    can_manage_users: false,
    can_manage_settings: false,
    can_manage_services: false,
    can_manage_inventory: false,
    can_process_payments: false,
    can_view_financial_reports: false,
  })
  const loading = ref(false)
  const error = ref('')

  const isAuthenticated = computed(() => Boolean(token.value))
  const roleLabel = computed(() => formatRoleLabel(user.value?.role))
  const defaultDashboardPath = computed(() => getDashboardPathForRole(user.value?.role))

  const initials = computed(() => {
    const name = user.value?.name || 'User'
    return name
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0]?.toUpperCase() || '')
      .join('')
  })

  function setSession(nextToken, nextUser, remember = true, nextPermissions = null) {
    token.value = nextToken
    user.value = nextUser
    if (nextPermissions) {
      permissions.value = nextPermissions
    } else if (!nextUser) {
      permissions.value = {
        can_manage_users: false,
        can_manage_settings: false,
        can_manage_services: false,
        can_manage_inventory: false,
        can_process_payments: false,
        can_view_financial_reports: false,
      }
    }
    rememberSession.value = Boolean(remember)

    localStorage.removeItem('auth_token')
    sessionStorage.removeItem('auth_token')

    if (nextToken) {
      if (remember) {
        localStorage.setItem('auth_token', nextToken)
        localStorage.setItem('remember_me', '1')
      } else {
        sessionStorage.setItem('auth_token', nextToken)
        localStorage.removeItem('remember_me')
      }
    }
  }

  function clearSession() {
    setSession('', null, false)
  }

  async function login(identifier, password, remember = false) {
    loading.value = true
    error.value = ''
    try {
      const trimmed = String(identifier || '').trim()
      const { data } = await api.post('/login', {
        login: trimmed,
        password,
        remember: Boolean(remember),
      })
      setSession(data.token, data.user, remember, data.permissions || null)

      if (remember) {
        localStorage.setItem('remembered_staff_login', trimmed)
      } else {
        localStorage.removeItem('remembered_staff_login')
      }

      return data.redirect_to || getDashboardPathForRole(data.user?.role)
    } catch (err) {
      error.value = formatApiError(err, 'Invalid login credentials.')
      return ''
    } finally {
      loading.value = false
    }
  }

  async function fetchMe() {
    if (!token.value) return null
    try {
      const { data } = await api.get('/me')
      user.value = data.user
      if (data.permissions) {
        permissions.value = data.permissions
      }
      return data.user
    } catch {
      clearSession()
      return null
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await api.post('/logout')
      }
    } catch {
      // Clear local session even if server token already expired
    } finally {
      clearSession()
    }
  }

  return {
    token,
    user,
    permissions,
    loading,
    error,
    rememberSession,
    isAuthenticated,
    roleLabel,
    defaultDashboardPath,
    initials,
    login,
    fetchMe,
    logout,
    clearSession,
    getDashboardPathForRole,
  }
})
