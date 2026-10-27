/** Entity-ID nach Präfix-Register: Präfix (3 Buchstaben) + 17 Zeichen Crockford-Base32; Pendant zu `IdGenerator::isValid` im Backend. */
const ENTITY_ID_RE = /^[a-z]{3}[0-9a-hjkmnp-tv-z]{17}$/i

export function isValidEntityId(id: string | null | undefined): boolean {
  return typeof id === 'string' && ENTITY_ID_RE.test(id)
}
