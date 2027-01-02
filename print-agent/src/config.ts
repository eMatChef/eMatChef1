import { chmod, mkdir, readFile, writeFile } from 'node:fs/promises'
import { homedir } from 'node:os'
import { dirname, join } from 'node:path'

export type PrinterMapping = {
  preset_id: string
  os_printer_name: string
  enabled?: boolean
}

export type AgentConfig = {
  apiBase: string
  auth?: string
  printers: PrinterMapping[]
}

const CONFIG_PATH = join(homedir(), '.config', 'ematchef-print-agent', 'config.json')

export async function loadConfig(): Promise<AgentConfig> {
  try {
    const raw = await readFile(CONFIG_PATH, 'utf8')
    return JSON.parse(raw) as AgentConfig
  } catch (err) {
    // Eine kaputte Datei nicht still durch eine neue Kopplung ersetzen.
    if ((err as NodeJS.ErrnoException).code !== 'ENOENT') throw err
    return { apiBase: process.env.EMATCHEF_API_BASE?.replace(/\/$/, '') || '', printers: [] }
  }
}

export async function saveConfig(config: AgentConfig): Promise<void> {
  await mkdir(dirname(CONFIG_PATH), { recursive: true, mode: 0o700 })
  // Enthält den Zugang der Station: nur für diesen Benutzer lesbar.
  await writeFile(CONFIG_PATH, JSON.stringify(config, null, 2), { encoding: 'utf8', mode: 0o600 })
  await chmod(CONFIG_PATH, 0o600)
}

export function configPath(): string {
  return CONFIG_PATH
}
