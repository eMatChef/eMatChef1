import qrcode from 'qrcode-terminal'
import {
  UnpairedError,
  claimJob,
  downloadPdf,
  fetchPresets,
  pollPairing,
  reportResult,
  startPairing,
  syncPrinters,
} from './api.js'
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
  const presets = await fetchPresets(config)
  await syncPrinters(config, config.printers)
  if (!config.printers.length) {
    console.log(`\nNoch kein Drucker zugeordnet. Trage ihn unter «printers» ein und starte neu:\n${configPath()}`)
    for (const preset of presets) console.log(`  preset_id ${preset.id}  ${preset.name}`)
  }
  for (;;) {
    try {
      const job = await claimJob(config)
      if (!job) {
        await sleep(pollMs)
        continue
      }
      console.log(`Drucke: ${job.title} → ${job.os_printer_name}`)
      let error = ''
      try {
        await printPdf(job.os_printer_name, await downloadPdf(config, job.pdf_url))
      } catch (err) {
        if (err instanceof UnpairedError) throw err
        error = messageOf(err)
      }
      await report(config, job.id, error)
      console.log(error ? `Fehlgeschlagen: ${error}` : `Fertig: ${job.id}`)
    } catch (err) {
      if (err instanceof UnpairedError) throw err
      console.error(messageOf(err))
      await sleep(pollMs)
    }
  }
}

/** Ohne Rückmeldung gäbe der Server den Auftrag nach zwei Minuten nochmals frei und er würde doppelt gedruckt. */
async function report(config: AgentConfig, jobId: string, error: string): Promise<void> {
  for (let attempt = 1; ; attempt += 1) {
    try {
      await reportResult(config, jobId, !error, error)
      return
    } catch (err) {
      if (err instanceof UnpairedError || attempt >= 10) throw err
      await sleep(pollMs)
    }
  }
}

function messageOf(err: unknown): string {
  return err instanceof Error ? err.message : String(err)
}

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

const config = await ensurePaired(await loadConfig())
try {
  await loop(config)
} catch (err) {
  if (err instanceof UnpairedError) await saveConfig({ apiBase: config.apiBase, printers: config.printers })
  console.error(messageOf(err), err instanceof UnpairedError ? 'Beim nächsten Start wird neu gekoppelt.' : '')
  process.exit(1)
}
