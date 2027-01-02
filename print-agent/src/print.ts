import { randomUUID } from 'node:crypto'
import { execFile } from 'node:child_process'
import { writeFile, unlink } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { promisify } from 'node:util'

const execFileAsync = promisify(execFile)

export async function printPdf(printerName: string, pdf: Buffer): Promise<void> {
  const path = join(tmpdir(), `ematchef-print-${randomUUID()}.pdf`)
  await writeFile(path, pdf, { mode: 0o600 })
  try {
    if (process.platform === 'win32') {
      const { print } = await import('pdf-to-printer')
      await print(path, { printer: printerName, silent: true, scale: 'noscale' })
      return
    }
    await execFileAsync('lp', ['-d', printerName, '-o', 'print-scaling=none', path])
  } finally {
    await unlink(path).catch(() => undefined)
  }
}
