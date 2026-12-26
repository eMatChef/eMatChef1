import apiClient from './apiClient'

export type WarehouseDeviceState =
  | { paired: false }
  | {
      paired: true
      device: { id: string; name: string }
      department: { id: string; name: string | null }
      users: { id: string; name: string }[]
    }

export interface WarehousePairingStart {
  request_id: string
  pair_url: string
  user_code: string
  poll_secret: string
  expires_at: string
  poll_interval_seconds: number
}

export type WarehousePairingPoll = { status: 'pending' | 'expired' } | { status: 'approved'; device_name?: string }

export interface WarehousePairingInfo {
  user_code: string
  expires_at: string
  departments: { id: string; name: string }[]
}

export interface WarehouseDeviceRow {
  id: string
  name: string
  created_at: string
  created_by: string | null
  expires_at: string
  last_seen_at: string | null
  last_unlock_at: string | null
  last_unlock_by: string | null
  active: boolean
  has_my_pin: boolean
  /** Personen mit PIN auf diesem Gerät; nur für mw/dc gefüllt. */
  pin_users: { id: string; name: string }[]
}

/** Lager-Gerät (devices.): gekoppelt? Mit Department und den Personen, die entsperren können. */
export async function getWarehouseDeviceState(): Promise<WarehouseDeviceState> {
  const res = await apiClient.get<WarehouseDeviceState>('/api/public/warehouse-device', { withCredentials: true })
  return res.data
}

export async function startWarehousePairing(): Promise<WarehousePairingStart> {
  const res = await apiClient.post<WarehousePairingStart>('/api/public/warehouse-device/pairing', {}, { withCredentials: true })
  return res.data
}

/** Bei Freigabe setzt die Antwort das Geräte-Cookie (HttpOnly). */
export async function pollWarehousePairing(requestId: string, pollSecret: string): Promise<WarehousePairingPoll> {
  const res = await apiClient.post<WarehousePairingPoll>(
    `/api/public/warehouse-device/pairing/${encodeURIComponent(requestId)}/poll`,
    { poll_secret: pollSecret },
    { withCredentials: true },
  )
  return res.data
}

/** Entsperren mit Person + PIN; setzt bei Erfolg die normalen Sitzungs-Cookies. */
export async function unlockWarehouseDevice(userId: string, pin: string): Promise<void> {
  await apiClient.post('/api/auth/device-unlock', { user_id: userId, pin }, { withCredentials: true })
}

export async function getWarehousePairing(token: string): Promise<WarehousePairingInfo> {
  const res = await apiClient.get<WarehousePairingInfo>(`/api/warehouse-devices/pairing/${encodeURIComponent(token)}`)
  return res.data
}

export async function approveWarehousePairing(token: string, departmentId: string, name: string): Promise<void> {
  await apiClient.post(`/api/warehouse-devices/pairing/${encodeURIComponent(token)}/approve`, {
    department_id: departmentId,
    name,
  })
}

function devicePath(departmentId: string, deviceId: string): string {
  return `/api/warehouse-devices/departments/${encodeURIComponent(departmentId)}/${encodeURIComponent(deviceId)}`
}

export async function listWarehouseDevices(departmentId: string): Promise<{ can_manage: boolean; devices: WarehouseDeviceRow[] }> {
  const res = await apiClient.get<{ can_manage: boolean; devices: WarehouseDeviceRow[] }>(
    `/api/warehouse-devices/departments/${encodeURIComponent(departmentId)}`,
  )
  return res.data
}

export async function revokeWarehouseDevice(departmentId: string, deviceId: string): Promise<void> {
  await apiClient.delete(devicePath(departmentId, deviceId))
}

/** Eigener PIN für dieses Gerät. */
export async function setDevicePin(departmentId: string, deviceId: string, pin: string): Promise<void> {
  await apiClient.put(`${devicePath(departmentId, deviceId)}/pin`, { pin })
}

/** Eigenen PIN löschen oder (mw/dc) den einer anderen Person zurücksetzen. */
export async function deleteDevicePin(departmentId: string, deviceId: string, userId: string): Promise<void> {
  await apiClient.delete(`${devicePath(departmentId, deviceId)}/pins/${encodeURIComponent(userId)}`)
}
