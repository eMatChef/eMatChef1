/**
 * Öffentliche Startseite (Entscheid PO 2026-12-15): Texte stehen in `public.landing.*` (de.json, Übersetzung in Weblate),
 * bearbeitet werden sie in «Site-Inhalt» über den Weg von «Hilfe bearbeiten». Die Datenbank (site_page `landing`) hält nur
 * Einstellungen ohne Text: Link des zweiten Buttons und die Icons der Karten.
 */

export const LANDING_TEXT_PREFIX = 'public.landing'

export const LANDING_CARD_BLOCKS = ['features', 'audiences'] as const
export type LandingCardBlock = (typeof LANDING_CARD_BLOCKS)[number]

/** Kartenkennung je Block: `f1…` (Funktionen), `a1…` (Für wen). */
export const LANDING_CARD_PREFIX: Record<LandingCardBlock, string> = { features: 'f', audiences: 'a' }

export interface LandingCard {
  id: string
  icon: string
  title: string
  text: string
}

export interface LandingSettings {
  secondaryCtaPath: string
  /** `<block>.<id>` → MDI-Icon */
  icons: Record<string, string>
}

export interface LandingDisplay {
  kicker: string
  heroTitle: string
  heroSubtitle: string
  primaryCta: string
  secondaryCta: string
  secondaryCtaPath: string
  introTitle: string
  introParagraph1: string
  introParagraph2: string
  featuresTitle: string
  features: LandingCard[]
  audiencesTitle: string
  audiences: LandingCard[]
  ctaTitleSrOnly: string
  ctaText: string
}

export const landingKey = (key: string): string => `${LANDING_TEXT_PREFIX}.${key}`
export const landingCardsKey = (block: LandingCardBlock): string => landingKey(`${block}.items`)

export function normalizeLandingSettings(raw: Record<string, unknown>): LandingSettings {
  const icons: Record<string, string> = {}
  if (raw.icons && typeof raw.icons === 'object') {
    for (const [key, value] of Object.entries(raw.icons as Record<string, unknown>)) {
      const icon = String(value ?? '').trim()
      if (icon.startsWith('mdi-')) icons[key] = icon.slice(0, 96)
    }
  }
  return { secondaryCtaPath: String(raw.secondaryCtaPath ?? '/faq').trim(), icons }
}

/** Nächste freie Kartenkennung eines Blocks (`f7`, `a4`, …). */
export function nextLandingCardId(block: LandingCardBlock, ids: string[]): string {
  const prefix = LANDING_CARD_PREFIX[block]
  const max = ids.reduce((n, id) => Math.max(n, id.startsWith(prefix) ? Number(id.slice(prefix.length)) || 0 : 0), 0)
  return `${prefix}${max + 1}`
}

/**
 * Anzeige der Startseite. `text` liefert den Text zu einem Schlüssel unter `public.landing` (leer = Teil ausgeblendet),
 * `cardIds` die Karten eines Blocks in Reihenfolge.
 */
export function resolveLandingDisplay(
  settings: LandingSettings,
  text: (key: string) => string,
  cardIds: (block: LandingCardBlock) => string[],
): LandingDisplay {
  const tx = (key: string) => text(key).trim()
  const cards = (block: LandingCardBlock): LandingCard[] =>
    cardIds(block)
      .map((id) => ({
        id,
        icon: settings.icons[`${block}.${id}`] ?? '',
        title: tx(`${block}.items.${id}.title`),
        text: tx(`${block}.items.${id}.text`),
      }))
      .filter((card) => card.title || card.text)

  return {
    kicker: tx('kicker'),
    heroTitle: tx('heroTitle'),
    heroSubtitle: tx('heroSubtitle'),
    primaryCta: tx('primaryCta'),
    secondaryCta: tx('secondaryCta'),
    secondaryCtaPath: settings.secondaryCtaPath,
    introTitle: tx('intro.title'),
    introParagraph1: tx('intro.p1'),
    introParagraph2: tx('intro.p2'),
    featuresTitle: tx('features.title'),
    features: cards('features'),
    audiencesTitle: tx('audiences.title'),
    audiences: cards('audiences'),
    ctaTitleSrOnly: tx('cta.titleSrOnly'),
    ctaText: tx('cta.text'),
  }
}

/** Teilt CTA-Fliesstext, wenn eine FAQ-Phrase vorkommt (für RouterLink in der Landing). */
export function parseLandingCtaFaqLink(
  text: string,
): { before: string; link: string; after: string } | null {
  const trimmed = text.trim()
  if (!trimmed) return null

  const patterns = [
    /häufigen Fragen/i,
    /häufige Fragen/i,
    /frequently asked questions/i,
    /questions\s*(?:&|and)\s*answers/i,
    /\bFAQ\b/,
  ]

  for (const re of patterns) {
    const match = trimmed.match(re)
    if (match?.index !== undefined) {
      return {
        before: trimmed.slice(0, match.index),
        link: match[0],
        after: trimmed.slice(match.index + match[0].length),
      }
    }
  }

  return null
}
