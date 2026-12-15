import { describe, expect, it } from 'vitest'
import { buildLandingSavePayload, normalizeLandingContent, resolveLandingDisplay } from './publicLanding'

describe('Landing «Für wen»-Bereich', () => {
  it('Editor: fehlender Block füllt die Vorlage, leere Liste bleibt leer', () => {
    expect(normalizeLandingContent({}).de.audiences.length).toBe(3)
    const cleared = normalizeLandingContent({ locales: { de: { audiences: { title: 'X', items: [] } } } })
    expect(cleared.de.audiences).toEqual([])
    expect(cleared.de.audiencesTitle).toBe('X')
  })

  it('Speichern und öffentliche Anzeige übernehmen Titel und Karten', () => {
    const content = normalizeLandingContent({})
    content.de.audiencesTitle = 'Für wen?'
    content.de.audiences = [{ icon: 'mdi-tent', title: 'Abteilungen', text: 'Text' }]
    const display = resolveLandingDisplay(buildLandingSavePayload(content), 'de-CH')
    expect(display.audiencesTitle).toBe('Für wen?')
    expect(display.audiences).toEqual([{ icon: 'mdi-tent', title: 'Abteilungen', text: 'Text' }])
  })

  it('Öffentliche Seite zeigt ohne gespeicherten Block nichts an', () => {
    expect(resolveLandingDisplay({ heroTitle: 'H' }, 'de').audiences).toEqual([])
  })
})
