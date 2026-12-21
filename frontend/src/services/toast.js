export function notify(message, type = 'success', duration = 4200) {
  if (typeof window === 'undefined') return
  window.dispatchEvent(new CustomEvent('pitstop:toast', { detail: { message, type, duration } }))
}
