import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api, { formatApiError } from '@/services/api'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('auth_token') || '')
  const user = ref(null)
  const loading = ref(false)
  const error = ref('')

  const isAuthenticated = computed(() => Boolean(token.value))
  const initials = computed(() => {
    const name = user.value?.name || 'User'
    return name
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0]?.toUpperCase() || '')
      .join('')
  })

  function setSession(nextToken, nextUser) {
    token.value = nextToken
    user.value = nextUser
    if (nextToken) {
      localStorage.setItem('auth_token', nextToken)
    } else {
      localStorage.removeItem('auth_token')
    }
  }

  function clearSession() {
    setSession('', null)
  }

  async function login(email, password) {
    loading.value = true
    error.value = ''
    try {
      const { data } = await api.post('/login', { email, password })
      setSession(data.token, data.user)
      return true
    } catch (err) {
      error.value = formatApiError(err, 'Invalid credentials')
      return false
    } finally {
      loading.value = false
    }
  }

  async function fetchMe() {
    if (!token.value) return null
    try {
      const { data } = await api.get('/me')
      user.value = data.user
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
    loading,
    error,
    isAuthenticated,
    initials,
    login,
    fetchMe,
    logout,
    clearSession,
  }
})
