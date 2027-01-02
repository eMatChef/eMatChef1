import qrcode from 'qrcode-terminal'
import { claimJob, downloadPdf, pollPairing, reportResult, startPairing, syncPrinters } from './api.js'
import { configPath, loadConfig, saveConfig, type AgentConfig } from './config.js'
import { printPdf } from './print.js'

const pollMs = Number(process.env.EMATCHEF_POLL_MS || 3000)

async function ensurePaired(config: AgentConfig): Promise<AgentConfig> {
  if (config.auth && config.apiBase) return config
  const apiBase = config.apiBase || process.env.EMATCHEF_API_BASE?.replace(/\/$/, '')
  if (!apiBase) {
    console.error('Set EMATCHEF_API_BASE, e.g. https://app.ematchef.test')
    process.exit(1)
  }
  const pairing = await startPairing(apiBase)
  console.log('\nKopplung: Scan den QR in eMatChef oder öffne die URL.\n')
  console.log(`Kurzcode: ${pairing.user_code}\n`)
  qrcode.generate(pairing.pair_url, { small: true })
  console.log(`\n${pairing.pair_url}\n`)
  for (;;) {
    await sleep(pairing.poll_interval_seconds * 1000)
    const result = await pollPairing(apiBase, pairing.request_id, pairing.poll_secret)
    if (result.status === 'approved' && result.auth) {
      const next: AgentConfig = { apiBase, auth: result.auth, printers: config.printers }
      await saveConfig(next)
      console.log(`Gekoppelt. Konfiguration: ${configPath()}`)
      return next
    }
    if (result.status === 'expired') {
      throw new Error('Kopplung abgelaufen')
    }
    process.stdout.write('.')
  }
}

async function loop(config: AgentConfig): Promise<void> {
  if (config.printers.length) {
    await syncPrinters(config, config.printers)
  }
  for (;;) {
    try {
      const job = await claimJob(config)
      if (!job) {
        await sleep(pollMs)
        continue
      }
      console.log(`Drucke: ${job.title} → ${job.os_printer_name}`)
      const pdf = await downloadPdf(config, job.pdf_url)
      await printPdf(job.os_printer_name, pdf)
      await reportResult(config, job.id, true)
      console.log('Fertig:', job.id)
    } catch (err) {
      const message = err instanceof Error ? err.message : String(err)
      console.error(message)
      await sleep(pollMs)
    }
  }
}

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

const config = await ensurePaired(await loadConfig())
await loop(config)