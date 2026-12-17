/** Browser erlauben getUserMedia nur in Secure Contexts (HTTPS, localhost, 127.0.0.1). */
export function isSecureCameraContext(): boolean {
  return typeof window !== 'undefined' && window.isSecureContext === true
}

export function hasGetUserMedia(): boolean {
  return typeof navigator !== 'undefined' && typeof navigator.mediaDevices?.getUserMedia === 'function'
}

export function canRequestCamera(): boolean {
  return isSecureCameraContext() && hasGetUserMedia()
}

/** Alle offenen Kamera-Streams der App: Sicherheitsnetz, damit nach dem Schliessen nichts weiterläuft. */
const openStreams = new Set<MediaStream>()

export async function openCameraStream(constraints: MediaStreamConstraints): Promise<MediaStream> {
  const stream = await navigator.mediaDevices.getUserMedia(constraints)
  openStreams.add(stream)
  return stream
}

export function stopCameraStream(stream: MediaStream | null | undefined): void {
  if (!stream) return
  stream.getTracks().forEach((track) => track.stop())
  openStreams.delete(stream)
}

export function stopAllCameraStreams(): void {
  openStreams.forEach((stream) => stopCameraStream(stream))
  if (import.meta.env.DEV) {
    // shortcut: Diagnose für den Kamera-Punkt im Tab; entfernen, sobald das Freigeben bestätigt ist.
    console.debug('[scan] Kamera geschlossen, offene Streams:', openStreams.size)
  }
}
