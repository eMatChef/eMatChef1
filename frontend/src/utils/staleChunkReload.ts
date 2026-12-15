/**
 * Nach einem Deploy sind die Code-Teile (Chunks) der alten Version weg. Ein offener Tab mit der alten Version
 * kann Seiten dann nicht mehr nachladen (der Server liefert index.html statt JavaScript), und die Navigation
 * bleibt hängen. In diesem Fall die Zielseite einmal neu laden, damit die aktuelle Version geladen wird.
 */

const RELOAD_KEY = 'emc_stale_chunk_reload_at'
/** Kein zweiter Reload in diesem Zeitraum: verhindert eine Schleife, falls der Chunk wirklich fehlt. */
const RELOAD_COOLDOWN_MS = 30_000

const CHUNK_ERROR_PATTERNS = [
  /Failed to fetch dynamically imported module/i,
  /error loading dynamically imported module/i,
  /Importing a module script failed/i,
  /Expected a JavaScript.*module script/i,
  /Unable to preload CSS/i,
]

export function isStaleChunkError(error: unknown): boolean {
  const message = error instanceof Error ? error.message : typeof error === 'string' ? error : ''
  return message !== '' && CHUNK_ERROR_PATTERNS.some((pattern) => pattern.test(message))
}

type ReloadDeps = {
  storage: Pick<Storage, 'getItem' | 'setItem'>
  now: () => number
  assign: (url: string) => void
}

function defaultDeps(): ReloadDeps {
  return {
    storage: window.sessionStorage,
    now: () => Date.now(),
    assign: (url) => window.location.assign(url),
  }
}

/** Lädt `targetPath` (oder die aktuelle Seite) neu; false, wenn kurz zuvor schon neu geladen wurde. */
export function reloadForStaleChunk(targetPath?: string, deps: ReloadDeps = defaultDeps()): boolean {
  let last = 0
  try {
    last = Number(deps.storage.getItem(RELOAD_KEY) || 0)
  } catch {
    // sessionStorage nicht verfügbar: trotzdem einmal neu laden.
  }
  const now = deps.now()
  if (last > 0 && now - last < RELOAD_COOLDOWN_MS) return false
  try {
    deps.storage.setItem(RELOAD_KEY, String(now))
  } catch {
    // ignore
  }
  const target = targetPath && targetPath.startsWith('/') && !targetPath.startsWith('//') ? targetPath : null
  deps.assign(target ?? window.location.href)
  return true
}
