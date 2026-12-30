// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import { formatForPrint } from '@/utils/publicCodeFormat'

const CODE = '7K2Q9X4DE8M3P6R1TD'
const mocks = vi.hoisted(() => ({ resolveQr: vi.fn() }))
vi.mock('@/api/qr', () => ({ resolveQr: mocks.resolveQr }))
vi.mock('@/components/common/scan/ScanButton.vue', () => ({ default: { render: () => null } }))

import LabelScanField from './LabelScanField.vue'

let app: ReturnType<typeof createApp> | null = null
afterEach(() => {
  app?.unmount()
  document.body.innerHTML = ''
})

async function mount(initial: string, departmentOfCode?: string) {
  mocks.resolveQr.mockReset().mockResolvedValue({
    state: 'reserved',
    department: departmentOfCode ? { id: departmentOfCode, name: 'X' } : undefined,
  })
  const code = ref(initial)
  const el = document.body.appendChild(document.createElement('div'))
  app = createApp({
    render: () => h(LabelScanField, { departmentId: 'odp1', modelValue: code.value, 'onUpdate:modelValue': (v: string) => { code.value = v } }),
  }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await nextTick()
  await new Promise((r) => setTimeout(r, 0))
  return { code, status: () => el.querySelector('[role=status]')?.textContent?.trim() }
}

describe('Etikett scannen', () => {
  it('accepts a scanned link and reports a free label of this department', async () => {
    const { code, status } = await mount(`https://qr.example.org/${CODE}`, 'odp1')
    expect(code.value).toBe(formatForPrint(CODE))
    expect(status()).toBe(de.components.labelScan.available)
    expect(mocks.resolveQr).toHaveBeenCalledTimes(1)
  })

  it('refuses labels of other departments', async () => {
    expect((await mount(CODE, 'other')).status()).toBe(de.components.labelScan.unavailable)
    expect((await mount(CODE)).status()).toBe(de.components.labelScan.unavailable)
  })

  it('may stay empty', async () => {
    const { status } = await mount('')
    expect(status()).toBe(de.components.labelScan.hint)
    expect(mocks.resolveQr).not.toHaveBeenCalled()
  })
})
