import apiClient from './apiClient'
import type { GaHelperAvailability } from '@/api/grossanlassStaffing'

export type HelperAccessAssignment = {
  id: string
  starts_at: string
  ends_at: string
  status: string
  task_title: string | null
  group_name: string | null
}

export type HelperAccessOverview = {
  department_name: string
  helper_name: string
  expires_at: string
  availability: GaHelperAvailability[]
  assignments: HelperAccessAssignment[]
}

const base = (token: string) => `/api/public/ga-helper/${encodeURIComponent(token)}`

export async function getHelperAccess(token: string): Promise<HelperAccessOverview> {
  return (await apiClient.get<HelperAccessOverview>(base(token))).data
}

export async function addHelperAccessAvailability(token: string, startsAt: string, endsAt: string): Promise<GaHelperAvailability> {
  return (await apiClient.post<GaHelperAvailability>(`${base(token)}/availability`, { starts_at: startsAt, ends_at: endsAt })).data
}

export async function removeHelperAccessAvailability(token: string, availabilityId: string): Promise<void> {
  await apiClient.delete(`${base(token)}/availability/${availabilityId}`)
}
