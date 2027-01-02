/**
 * QR-Code-Format: 18 Zeichen = 2 Blöcke à 8 Zufallszeichen + 1 Prüfzeichen.
 * Prüfung je Block: Σ (Position 1–9 × Zeichenwert) ≡ 0 mod 31.
 * Gleiche Prüflogik im Backend: backend/src/Service/Public/PublicCodeFormat.php
 * (dort auch die Erzeugung; Codes entstehen nur im Backend).
 */
export const PUBLIC_CODE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWX'
export const PUBLIC_CODE_LENGTH = 18

const BLOCK = 9
const MODULUS = 31

function blockSum(block: string): number {
  let sum = 0
  for (let i = 0; i < block.length; i++) {
    const value = PUBLIC_CODE_ALPHABET.indexOf(block[i])
    if (value < 0) return -1
    sum += (i + 1) * value
  }
  return sum % MODULUS
}

const BARE_RE = /^(.{0,3}?)([0-9A-HJKMNP-TV-X]{9})-?([0-9A-HJKMNP-TV-X]{9})$/i
/**
 * Adresse auf einem eMatChef-Host mit dem Code am Ende des Pfads, danach höchstens Abfrage oder Anker. Die Trennzeichen
 * sind offen, weil ein Scanner mit US-Layout auf einer CH-Tastatur «:» als «é», «/» als «-», «?» als «_» und «-» als «'» schreibt.
 */
const URL_RE =
  /^(?:.{0,3}?https?[^a-z0-9.]{1,8})?(?:[a-z0-9'-]+\.)*(?:ematchef\.(?:ch|test)|localhost)(?:[^a-z0-9.]{1,2}\d{2,5})?[/-](?:[a-z0-9/-]*[/-])?([0-9A-HJKMNP-TV-X]{9})-?([0-9A-HJKMNP-TV-X]{9})[/.-]?(?:[?#_*].*)?$/i

/**
 * Erkennt nur den genauen Code (Gross-/Kleinschreibung und Leerzeichen egal, Bindestrich in der Mitte erlaubt), denselben
 * mit höchstens drei Zeichen Scanner-Vorspann und eine Adresse auf einem eMatChef-Host. Fremde Barcodes ergeben null.
 */
export function normalizePublicCode(input: string): string | null {
  const clean = input.replace(/\s+/g, '')
  const bare = BARE_RE.exec(clean)
  if (bare) {
    const code = (bare[2]! + bare[3]!).toUpperCase()
    // Mit Vorspann nur bei stimmenden Prüfzeichen: sonst gälte jeder Versandcode mit 19 bis 21 Zeichen als Tippfehler.
    return bare[1] === '' || (isValidPublicCode(code) && !/^\d+$/.test(code)) ? code : null
  }
  const url = URL_RE.exec(clean)
  return url ? (url[1]! + url[2]!).toUpperCase() : null
}

/**
 * Sicher ein eMatChef-Code. Reine Ziffernfolgen zählen nicht dazu: 18 Ziffern sind ein Versandcode (SSCC), dessen
 * Ziffern zufällig zu den Prüfzeichen passen können; erzeugte Codes bestehen praktisch nie nur aus Ziffern.
 */
export function isOwnPublicCode(input: string): boolean {
  const code = normalizePublicCode(input)
  return code !== null && isValidPublicCode(code) && !/^\d+$/.test(code)
}

/** 1 oder 2 für den ersten fehlerhaften Block, null wenn beide Blöcke stimmen. */
export function faultyBlock(code: string): 1 | 2 | null {
  if (blockSum(code.slice(0, BLOCK)) !== 0) return 1
  if (blockSum(code.slice(BLOCK, 2 * BLOCK)) !== 0) return 2
  return null
}

export function isValidPublicCode(code: string): boolean {
  return /^[0-9A-HJKMNP-TV-X]{18}$/.test(code) && faultyBlock(code) === null
}

export function formatForPrint(code: string): string {
  return `${code.slice(0, BLOCK)}-${code.slice(BLOCK)}`
}

/** Gültige Codes, die sich in genau einem Zeichen unterscheiden. */
export function singleErrorCandidates(code: string): string[] {
  if (code.length !== PUBLIC_CODE_LENGTH || isValidPublicCode(code)) return []
  const candidates: string[] = []
  for (let pos = 0; pos < PUBLIC_CODE_LENGTH; pos++) {
    for (const char of PUBLIC_CODE_ALPHABET) {
      if (char === code[pos]) continue
      const candidate = code.slice(0, pos) + char + code.slice(pos + 1)
      if (isValidPublicCode(candidate)) candidates.push(candidate)
    }
  }
  return candidates
}
