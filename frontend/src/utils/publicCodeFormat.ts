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

/** Erkennt den Code als letzte 18 Zeichen am Ende der Eingabe, unabhängig vom Rest der URL. */
export function normalizePublicCode(input: string): string | null {
  const clean = input.replace(/[\s-]+/g, '').toUpperCase().replace(/[/?#.]+$/, '')
  const match = /([0-9A-HJKMNP-TV-X]{18})$/.exec(clean)
  return match ? match[1] : null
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
