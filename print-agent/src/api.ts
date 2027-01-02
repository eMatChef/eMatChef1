import type { AgentConfig, PrinterMapping } from './config.js'

export type PairingStart = {
  request_id: string
  pair_url: string
  user_code: string
  poll_secret: string
  poll_interval_seconds: number
}

export type ClaimedJob = {
  id: string
  title: string
  item_count: number
  preset_id: string
  os_printer_name: string
  pdf_url: string
}

/** Die Station wurde in eMatChef entkoppelt. */
export class UnpairedError extends Error {}

function check(res: Response, what: string): void {
  if (res.status === 401) throw new UnpairedError('Diese Station ist nicht mehr gekoppelt.')
  if (!res.ok) throw new Error(`${what}: HTTP ${res.status}`)
}

function headers(auth?: string): Record<string, string> {
  const h: Record<string, string> = { Accept: 'application/json' }
  if (auth) h.Authorization = auth
  return h
}

export async function startPairing(apiBase: string): Promise<PairingStart> {
  const res = await fetch(`${apiBase}/api/public/print-station/pairing`, { method: 'POST' })
  if (!res.ok) throw new Error(`Pairing start failed: ${res.status}`)
  return res.json() as Promise<PairingStart>
}

export async function pollPairing(
  apiBase: string,
  requestId: string,
  pollSecret: string,
): Promise<{ status: string; auth?: string }> {
  const res = await fetch(`${apiBase}/api/public/print-station/pairing/${encodeURIComponent(requestId)}/poll`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', ...headers() },
    body: JSON.stringify({ poll_secret: pollSecret }),
  })
  if (!res.ok) throw new Error(`Poll failed: ${res.status}`)
  return res.json() as Promise<{ status: string; auth?: string }>
}

export async function fetchPresets(config: AgentConfig): Promise<{ id: string; name: string }[]> {
  const res = await fetch(`${config.apiBase}/api/public/print-station`, { headers: headers(config.auth) })
  check(res, 'Station laden')
  const data = (await res.json()) as { paired: boolean; presets?: { id: string; name: string }[] }
  if (!data.paired) throw new UnpairedError('Diese Station ist nicht mehr gekoppelt.')
  return data.presets ?? []
}

export async function syncPrinters(config: AgentConfig, printers: PrinterMapping[]): Promise<void> {
  const res = await fetch(`${config.apiBase}/api/public/print-station/printers`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json', ...headers(config.auth) },
    body: JSON.stringify({ printers }),
  })
  check(res, 'Drucker melden')
}

export async function claimJob(config: AgentConfig): Promise<ClaimedJob | null> {
  const res = await fetch(`${config.apiBase}/api/public/print-station/jobs/claim`, {
    method: 'POST',
    headers: headers(config.auth),
  })
  check(res, 'Auftrag abholen')
  const data = (await res.json()) as { job: ClaimedJob | null }
  return data.job
}

export async function downloadPdf(config: AgentConfig, pdfUrl: string): Promise<Buffer> {
  const url = pdfUrl.startsWith('http') ? pdfUrl : `${config.apiBase}${pdfUrl}`
  const res = await fetch(url, { headers: headers(config.auth) })
  check(res, 'PDF laden')
  return Buffer.from(await res.arrayBuffer())
}

export async function reportResult(
  config: AgentConfig,
  jobId: string,
  success: boolean,
  message?: string,
): Promise<void> {
  const res = await fetch(
    `${config.apiBase}/api/public/print-station/jobs/${encodeURIComponent(jobId)}/result`,
    {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', ...headers(config.auth) },
      body: JSON.stringify({ success, message: message || '' }),
    },
  )
  check(res, 'Ergebnis melden')
}
