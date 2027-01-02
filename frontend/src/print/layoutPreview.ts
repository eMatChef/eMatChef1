import { getDepartment } from '@/api/departments'
import { listDepartmentActivities } from '@/api/activities'
import { getMaterialBatches, getMaterials } from '@/api/materials'
import type { PrintLayoutDefaultFor } from '@/api/printLayouts'
import { getContainerBatches, getStorageRacks } from '@/api/storageLocations'
import { getWorkshopTickets } from '@/api/workshop'
import type { LayoutSample } from '@/print/renderPrintLayout'

export type LayoutPreviewChoice = {
  id: string
  title: string
  sample: LayoutSample
}

function today(): string {
  return new Date().toLocaleDateString('de-CH')
}

function sample(partial: Partial<LayoutSample> & { label: string; public_url: string; public_code: string }): LayoutSample {
  return {
    name: partial.label,
    extra: '',
    serial: '',
    location: '',
    date: today(),
    department: '',
    status: '',
    text: '',
    logo_url: '/logo.png',
    ...partial,
  }
}

export async function loadLayoutPreviewChoices(
  departmentId: string,
  purpose: PrintLayoutDefaultFor,
): Promise<LayoutPreviewChoice[]> {
  const department = await getDepartment(departmentId).catch(() => null)
  const departmentName = department?.name || ''

  if (purpose === 'crate') {
    const crates = await getContainerBatches(departmentId)
    return crates.slice(0, 40).map((crate) => ({
      id: crate.id,
      title: crate.display_label || crate.label || crate.material_name,
      sample: sample({
        label: crate.display_label || crate.label || crate.material_name,
        public_url: '',
        public_code: '',
        serial: crate.serial_number || '',
        location: [crate.rack?.name, crate.slot?.name].filter(Boolean).join(' / '),
        department: departmentName,
        status: '',
      }),
    }))
  }

  if (purpose === 'storage') {
    const racks = await getStorageRacks(departmentId)
    return racks.slice(0, 20).map((rack) => ({
      id: rack.id,
      title: rack.name,
      sample: sample({
        label: rack.name,
        public_url: '',
        public_code: '',
        location: rack.storage_address_name || rack.name,
        department: departmentName,
      }),
    }))
  }

  if (purpose === 'activity') {
    const activities = await listDepartmentActivities(departmentId)
    return activities.slice(0, 40).map((activity) => ({
      id: activity.id,
      title: activity.name,
      sample: sample({
        label: activity.name,
        public_url: activity.public_url || '',
        public_code: activity.public_code || '',
        location: '',
        department: departmentName,
        status: activity.status || '',
      }),
    }))
  }

  if (purpose === 'workshop') {
    const tickets = await getWorkshopTickets(departmentId)
    return tickets.slice(0, 40).map((ticket) => ({
      id: ticket.id,
      title: ticket.title || ticket.id,
      sample: sample({
        label: ticket.title || ticket.id,
        public_url: ticket.public_url || '',
        public_code: ticket.public_code || '',
        serial: ticket.material_batch?.serial_number || '',
        department: departmentName,
        status: ticket.status_label || ticket.status,
      }),
    }))
  }

  const materials = await getMaterials(departmentId, { material_source: 'all' })
  const choices: LayoutPreviewChoice[] = []
  const shown = materials.slice(0, 20)
  const batchLists = await Promise.all(shown.map((material) => getMaterialBatches(material.id).catch(() => [])))
  for (const [index, material] of shown.entries()) {
    const batch = batchLists[index]?.[0]
    choices.push({
      id: batch?.id || material.id,
      title: material.name,
      sample: sample({
        label: material.name,
        public_url: batch?.public_url || '',
        public_code: batch?.public_code || '',
        serial: batch?.serial_number || batch?.label || '',
        location: material.location || material.storage_address?.name || '',
        department: departmentName,
        status: material.condition,
      }),
    })
  }
  return choices
}
