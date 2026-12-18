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

const OPEN_TIMEOUT_MS = 8000

/** Öffnet die Kamera; hängt der Browser (z. B. belegte Rückkamera unter Windows), bricht es nach 8 s ab und gibt einen spät kommenden Stream frei. */
export function openCameraStream(constraints: MediaStreamConstraints, timeoutMs = OPEN_TIMEOUT_MS): Promise<MediaStream> {
  return new Promise((resolve, reject) => {
    let timedOut = false
    const timer = setTimeout(() => {
      timedOut = true
      reject(new DOMException('Camera start timed out', 'AbortError'))
    }, timeoutMs)
    navigator.mediaDevices.getUserMedia(constraints).then(
      (stream) => {
        clearTimeout(timer)
        if (timedOut) {
          stream.getTracks().forEach((track) => track.stop())
          return
        }
        openStreams.add(stream)
        resolve(stream)
      },
      (err) => {
        clearTimeout(timer)
        reject(err)
      },
    )
  })
}

const REAR_LABEL = /back|rear|environment|world|rück|rueck|hinten/i
const FRONT_LABEL = /front|user|facing|face/i

/** Rückkamera aus der Geräteliste (Labels gibt es erst nach der Freigabe); null, wenn keine erkennbar ist. */
export function pickRearCamera(devices: { deviceId: string; label: string }[]): string | null {
  const rear = devices.find((d) => REAR_LABEL.test(d.label))
  if (rear) return rear.deviceId
  // Zwei Kameras, eine davon als Front erkennbar: die andere ist die Rückkamera.
  if (devices.length === 2) {
    const front = devices.findIndex((d) => FRONT_LABEL.test(d.label))
    if (front !== -1) return devices[1 - front]!.deviceId
  }
  return null
}

export async function listCameras(): Promise<{ deviceId: string; label: string }[]> {
  const devices = await navigator.mediaDevices.enumerateDevices()
  return devices.filter((d) => d.kind === 'videoinput' && d.deviceId).map((d) => ({ deviceId: d.deviceId, label: d.label }))
}

const CAMERA_PREF_KEY = 'ematchef.scanner.cameraId'

/** Gewählte Kamera pro Browser (nur die Geräte-ID). */
export function readPreferredCameraId(): string | null {
  try {
    return localStorage.getItem(CAMERA_PREF_KEY)
  } catch {
    return null
  }
}

export function writePreferredCameraId(deviceId: string | null): void {
  try {
    if (deviceId) localStorage.setItem(CAMERA_PREF_KEY, deviceId)
    else localStorage.removeItem(CAMERA_PREF_KEY)
  } catch {
    // privater Modus: dann eben ohne Merken
  }
}

export function stopCameraStream(stream: MediaStream | null | undefined): void {
  if (!stream) return
  stream.getTracks().forEach((track) => track.stop())
  openStreams.delete(stream)
}

export function stopAllCameraStreams(): void {
  openStreams.forEach((stream) => stopCameraStream(stream))
}
