import { describe, expect, it } from 'vitest'
import de from '@/locales/de.json'
import { nextLandingCardId, normalizeLandingSettings, resolveLandingDisplay } from './publicLanding'

describe('Startseite', () => {
  it('baut die Anzeige aus Texten, Karten-Ids und Icons', () => {
    const texts: Record<string, string> = {
      heroTitle: ' Titel ',
      'audiences.title': 'Für wen?',
      'audiences.items.a1.title': 'Abteilungen',
      'audiences.items.a1.text': 'Text',
      'audiences.items.a2.title': '',
      'audiences.items.a2.text': '',
    }
    const display = resolveLandingDisplay(
      normalizeLandingSettings({ icons: { 'audiences.a1': 'mdi-tent', 'audiences.a2': 'kein-mdi' } }),
      (key) => texts[key] ?? '',
      (block) => (block === 'audiences' ? ['a1', 'a2'] : []),
    )
    expect(display.heroTitle).toBe('Titel')
    expect(display.secondaryCtaPath).toBe('/faq')
    expect(display.features).toEqual([])
    expect(display.audiences).toEqual([{ id: 'a1', icon: 'mdi-tent', title: 'Abteilungen', text: 'Text' }])
  })

  it('vergibt die nächste freie Karten-Id', () => {
    expect(nextLandingCardId('features', ['f1', 'f6', 'a9'])).toBe('f7')
    expect(nextLandingCardId('audiences', [])).toBe('a1')
  })

  it('de.json enthält die Startseite mit beiden Kartenblöcken', () => {
    expect(Object.keys(de.public.landing.features.items)).toHaveLength(6)
    expect(Object.keys(de.public.landing.audiences.items)).toEqual(['a1', 'a2', 'a3'])
  })
})
