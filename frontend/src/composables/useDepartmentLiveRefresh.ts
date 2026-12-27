import { type MaybeRefOrGetter, onActivated, onDeactivated, onUnmounted, toValue, watch } from 'vue'
import { useBackgroundPoll } from '@/composables/useBackgroundPoll'
import { onDataChanged } from '@/utils/dataChanged'

/** Standard-Intervall für Listen/Dashboard (andere User, ohne F5). */
export const DEPARTMENT_LIVE_REFRESH_MS = 30_000

/**
 * Periodisches Nachladen im sichtbaren Tab (pausiert bei hidden / optional busy).
 * Damit Änderungen anderer User erscheinen. Eigene Änderungen (auch aus einem anderen Tab) lösen es sofort aus;
 * ist die Ansicht gerade nicht sichtbar, sobald sie es wieder ist.
 */
export function useDepartmentLiveRefresh(options: {
  departmentId: MaybeRefOrGetter<string | undefined>
  reload: (opts?: { silent?: boolean }) => void | Promise<void>
  enabled?: MaybeRefOrGetter<boolean>
  isBusy?: () => boolean
  intervalMs?: number
}) {
  const intervalMs = options.intervalMs ?? DEPARTMENT_LIVE_REFRESH_MS

  const enabled = () => {
    if (!toValue(options.departmentId)) return false
    return options.enabled === undefined || toValue(options.enabled)
  }

  let changed = false
  let active = true
  let reloading = false
  let timer: ReturnType<typeof setTimeout> | undefined

  async function reload() {
    changed = false
    reloading = true
    try {
      await options.reload({ silent: true })
    } finally {
      reloading = false
    }
  }

  function reloadIfChanged() {
    if (changed && active && enabled() && !document.hidden && !options.isBusy?.()) void reload()
  }

  const stopListening = onDataChanged(() => {
    // Was das Nachladen selbst speichert (z. B. fehlende QR-Codes), darf es nicht erneut auslösen
    if (reloading) return
    changed = true
    clearTimeout(timer)
    timer = setTimeout(reloadIfChanged, 400)
  })

  watch(enabled, reloadIfChanged)
  onActivated(() => {
    active = true
    reloadIfChanged()
  })
  onDeactivated(() => {
    active = false
  })
  onUnmounted(() => {
    clearTimeout(timer)
    stopListening()
  })

  return useBackgroundPoll({ intervalMs, enabled, isBusy: options.isBusy, poll: reload })
}
