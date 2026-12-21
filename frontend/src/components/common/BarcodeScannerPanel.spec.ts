// @vitest-environment jsdom
import { createApp, h, nextTick, ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'

const m = vi.hoisted(() => ({ resolveStart: null as null | ((c: { stop: () => void }) => void) }))

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))
const track = { stop: vi.fn() }
vi.mock('@/utils/cameraAccess', () => ({
  canRequestCamera: () => true,
  openCameraStream: async () => ({ getTracks: () => [track], getVideoTracks: () => [] }),
  listCameras: async () => [],
  pickRearCamera: () => null,
  readPreferredCameraId: () => null,
  writePreferredCameraId: () => undefined,
  stopCameraStream: (s: { getTracks: () => { stop: () => void }[] } | null) => s?.getTracks().forEach((t) => t.stop()),
}))
vi.mock('@zxing/browser', () => ({
  BrowserMultiFormatReader: class {
    decodeFromStream() {
      return new Promise((resolve) => {
        m.resolveStart = resolve
      })
    }
  },
}))

vi.mock('vuetify/components/VIcon', async () => {
  const { h } = await import('vue')
  return { VIcon: { render: () => h('i') } }
})

import BarcodeScannerPanel from './BarcodeScannerPanel.vue'

describe('BarcodeScannerPanel', () => {
  it('releases the camera when it was closed while the start was still pending', async () => {
    const active = ref(true)
    const el = document.createElement('div')
    // jsdom kennt kein Abspielen von Medien
    window.HTMLMediaElement.prototype.pause = vi.fn()
    window.HTMLMediaElement.prototype.load = vi.fn()
    const root = createApp({ render: () => h(BarcodeScannerPanel, { active: active.value }) })
    root.mount(el)
    await new Promise((r) => setTimeout(r, 0))
    expect(m.resolveStart).not.toBeNull()

    active.value = false
    await nextTick()

    // Kamera kommt erst nach dem Schliessen: Stream und Reader müssen sofort wieder frei werden.
    const controls = { stop: vi.fn() }
    m.resolveStart!(controls)
    await nextTick()
    await nextTick()

    expect(controls.stop).toHaveBeenCalled()
    expect(track.stop).toHaveBeenCalled()
    root.unmount()
  })
})
