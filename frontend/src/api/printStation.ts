import apiClient from '@/api/apiClient'

export type PrintStationInfo = {
  id: string
  name: string
  created_at: string
  last_seen_at: string | null
  online: boolean
  printers: { preset_id: string; os_printer_name: string; enabled: boolean }[]
}

export async function listPrintStations(departmentId: string): Promise<{
  stations: PrintStationInfo[]
  has_online: boolean
}> {
  const res = await apiClient.get(`/api/print-stations/departments/${encodeURIComponent(departmentId)}`)
  return res.data
}

export type PrintStationJob = {
  id: string
  title: string
  status: 'pending' | 'claimed' | 'done' | 'failed'
  created_at: string
  result_message: string | null
}

export async function listPrintStationJobs(departmentId: string): Promise<PrintStationJob[]> {
  const res = await apiClient.get(`/api/print-stations/departments/${encodeURIComponent(departmentId)}/jobs`)
  return res.data.jobs
}

export async function revokePrintStation(departmentId: string, stationId: string): Promise<void> {
  await apiClient.delete(
    `/api/print-stations/departments/${encodeURIComponent(departmentId)}/${encodeURIComponent(stationId)}`,
  )
}

export async function getPrintStationPairing(token: string): Promise<{
  user_code: string
  expires_at: string
  departments: { id: string; name: string }[]
}> {
  const res = await apiClient.get(`/api/print-stations/pairing/${encodeURIComponent(token)}`)
  return res.data
}

export async function approvePrintStationPairing(
  token: string,
  departmentId: string,
  name: string,
): Promise<void> {
  await apiClient.post(`/api/print-stations/pairing/${encodeURIComponent(token)}/approve`, {
    department_id: departmentId,
    name,
  })
}

export async function getPrintQueueStatus(departmentId: string): Promise<{ preset_ids: string[] }> {
  const res = await apiClient.get(
    `/api/departments/${encodeURIComponent(departmentId)}/print-queue/status`,
  )
  return res.data
}

export async function submitPrintQueueJob(
  departmentId: string,
  payload: {
    preset_id: string
    title: string
    item_count: number
    pdf_base64: string
  },
): Promise<{ id: string; status: string; title: string }> {
  const res = await apiClient.post(
    `/api/departments/${encodeURIComponent(departmentId)}/print-queue`,
    payload,
  )
  return res.data
}
