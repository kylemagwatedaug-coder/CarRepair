import axios from 'axios'

let onUnauthorized = null

export function setUnauthorizedHandler(handler) {
  onUnauthorized = handler
}

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  timeout: 30000,
})

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('auth_token') || sessionStorage.getItem('auth_token')
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401 && onUnauthorized) {
      onUnauthorized()
    }
    return Promise.reject(error)
  }
)

export function formatApiError(error, fallback = 'Request failed') {
  if (error?.response?.data?.message) {
    return error.response.data.message
  }
  if (error?.code === 'ECONNABORTED') {
    return 'The request timed out while waiting for the server. Please refresh to check if your update was already saved before trying again.'
  }
  if (error?.code === 'ERR_NETWORK' || [502, 503, 504].includes(error?.response?.status)) {
    return 'Cannot connect to the workshop server right now. Please make sure the server is running.'
  }
  if (error?.message) {
    return error.message
  }
  return fallback
}

export default api
