import type { MetricUnit } from '@/api/systemMonitoring'

function number(value: number, locale: string, digits = 1): string {
  return new Intl.NumberFormat(locale, { maximumFractionDigits: digits }).format(value)
}

function withUnit(value: number, unit: string, locale: string, digits = 0): string {
  return new Intl.NumberFormat(locale, {
    style: 'unit',
    unit,
    unitDisplay: unit === 'day' ? 'long' : 'short',
    maximumFractionDigits: digits,
  }).format(value)
}

/** Zeitdauer in der grössten sinnvollen Einheit, z. B. «3 Tage» oder «45 min». */
export function formatDuration(seconds: number, locale: string): string {
  const value = Math.max(0, seconds)
  if (value >= 2 * 86400) return withUnit(Math.floor(value / 86400), 'day', locale)
  if (value >= 2 * 3600) return withUnit(Math.floor(value / 3600), 'hour', locale)
  if (value >= 120) return withUnit(Math.floor(value / 60), 'minute', locale)
  return withUnit(value, 'second', locale)
}

export function formatBytes(bytes: number, locale: string): string {
  const units = ['B', 'kB', 'MB', 'GB', 'TB']
  let value = bytes
  let index = 0
  while (Math.abs(value) >= 1000 && index < units.length - 1) {
    value /= 1000
    index += 1
  }
  return `${number(value, locale, index === 0 ? 0 : 1)} ${units[index]}`
}

/** Wert mit Einheit. `ok` hat keinen Zahlenwert und wird als Zustand angezeigt. */
export function formatMetric(value: number, unit: MetricUnit, locale: string): string {
  switch (unit) {
    case 'percent':
      return `${number(value, locale)} %`
    case 'seconds':
      return value < 1 ? `${number(value * 1000, locale, 0)} ms` : value < 120 ? `${number(value, locale, 2)} s` : formatDuration(value, locale)
    case 'age':
      return formatDuration(value, locale)
    case 'bytes':
      return formatBytes(value, locale)
    case 'bytes_per_second':
      return `${formatBytes(value, locale)}/s`
    case 'per_second':
      return `${number(value, locale, value < 1 ? 3 : 1)}/s`
    default:
      return number(value, locale, Math.abs(value) >= 10 ? 0 : 2)
  }
}

export function formatTimestamp(seconds: number, locale: string, withDate = true): string {
  return new Date(seconds * 1000).toLocaleString(locale, withDate ? { dateStyle: 'short', timeStyle: 'short' } : { timeStyle: 'short' })
}
