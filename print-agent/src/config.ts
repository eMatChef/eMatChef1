import { mkdir, readFile, writeFile } from 'node:fs/promises'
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
  } catch {
    return { apiBase: process.env.EMATCHEF_API_BASE?.replace(/\/$/, '') || '', printers: [] }
  }
}

export async function saveConfig(config: AgentConfig): Promise<void> {
  await mkdir(dirname(CONFIG_PATH), { recursive: true })
  await writeFile(CONFIG_PATH, JSON.stringify(config, null, 2), 'utf8')
}

export function configPath(): string {
  return CONFIG_PATH
}