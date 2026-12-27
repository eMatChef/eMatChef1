/** Signal nach jeder gespeicherten Änderung, auch an andere Tabs desselben Browsers: Listen laden im Hintergrund nach. */
const EVENT = 'ematchef:data-changed'
const channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel(EVENT)
const target = new EventTarget()

channel?.addEventListener('message', () => target.dispatchEvent(new Event(EVENT)))

export function notifyDataChanged(): void {
  target.dispatchEvent(new Event(EVENT))
  channel?.postMessage(null)
}

export function onDataChanged(listener: () => void): () => void {
  target.addEventListener(EVENT, listener)
  return () => target.removeEventListener(EVENT, listener)
}
