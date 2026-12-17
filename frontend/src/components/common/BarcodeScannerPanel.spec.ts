// @vitest-environment jsdom
import { createApp, h, nextTick, ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'

const m = vi.hoisted(() => ({ resolveStart: null as null | ((c: { stop: () => void }) => void) }))

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))
vi.mock('@/utils/cameraAccess', () => ({ canRequestCamera: () => true }))
vi.mock('@zxing/browser', () => ({
  BrowserMultiFormatReader: class {
    decodeFromConstraints() {
      return new Promise((resolve) => {
        m.resolveStart = resolve
      })
    }
  },
}))

import BarcodeScannerPanel from './BarcodeScannerPanel.vue'

describe('BarcodeScannerPanel', () => {
  it('releases the camera when it was closed while the start was still pending', async () => {
    const active = ref(true)
    const el = document.createElement('div')
    // jsdom kennt kein Abspielen von Medien
    window.HTMLMediaElement.prototype.pause = vi.fn()
    const root = createApp({ render: () => h(BarcodeScannerPanel, { active: active.value }) })
    root.mount(el)
    await nextTick()
    await nextTick()
    expect(m.resolveStart).not.toBeNull()

    const video = el.querySelector('video') as HTMLVideoElement
    active.value = false
    await nextTick()

    // Kamera kommt erst nach dem Schliessen: Stream und Reader müssen sofort wieder frei werden.
    const track = { stop: vi.fn() }
    Object.defineProperty(video, 'srcObject', { value: { getTracks: () => [track] }, writable: true })
    const controls = { stop: vi.fn() }
    m.resolveStart!(controls)
    await nextTick()
    await nextTick()

    expect(controls.stop).toHaveBeenCalled()
    expect(track.stop).toHaveBeenCalled()
    expect(video.srcObject).toBeNull()
    root.unmount()
  })
})
