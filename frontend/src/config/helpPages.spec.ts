import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { GA_HELP_TOPICS } from '@/config/gaHelp'
import {
  DEPARTMENT_HELP_TOPICS,
  HELP_PAGES,
  departmentHelpTopicForRoute,
  helpDocsUrl,
  helpQuickKey,
} from '@/config/helpPages'
import de from '@/locales/de.json'
import en from '@/locales/en.json'

function routeNames(): string[] {
  const router = readFileSync(resolve(process.cwd(), 'src/router/index.ts'), 'utf8')
  return [...new Set([...router.matchAll(/name: '([A-Za-z0-9_]+)'/g)].map((m) => m[1]!))]
}

function lookup(messages: unknown, key: string): unknown {
  return key.split('.').reduce<unknown>((acc, part) => (acc as Record<string, unknown> | undefined)?.[part], messages)
}

describe('help pages registry', () => {
  it('lists every named route (new routes need an entry)', () => {
    const missing = routeNames().filter((name) => !(name in HELP_PAGES))
    expect(missing).toEqual([])
  })

  it('only lists routes that exist in the router', () => {
    const names = new Set(routeNames())
    expect(Object.keys(HELP_PAGES).filter((name) => !names.has(name))).toEqual([])
  })

  it('points department and account pages to a known quick help topic', () => {
    for (const [name, page] of Object.entries(HELP_PAGES)) {
      if (page.area === 'department' || page.area === 'account') {
        if (page.topic) expect(DEPARTMENT_HELP_TOPICS, name).toContain(page.topic)
      }
    }
    expect(departmentHelpTopicForRoute('Activities')).toBe('activities')
    expect(departmentHelpTopicForRoute('GrossanlassHelferpool')).toBeNull()
    expect(departmentHelpTopicForRoute('Login')).toBeNull()
  })

  it('points grossanlass pages to a known GA topic', () => {
    const ids = new Set(GA_HELP_TOPICS.map((t) => t.id))
    for (const [name, page] of Object.entries(HELP_PAGES)) {
      if (page.area === 'grossanlass' && page.topic) expect(ids.has(page.topic), name).toBe(true)
    }
  })

  it('has German and English texts for every department topic', () => {
    for (const id of DEPARTMENT_HELP_TOPICS) {
      for (const key of [helpQuickKey.title(id), helpQuickKey.summary(id)]) {
        expect(typeof lookup(de, key), `de ${key}`).toBe('string')
        expect(typeof lookup(en, key), `en ${key}`).toBe('string')
      }
      // Punkte sind in der App bearbeitbar (hinzufügen/entfernen); neue kommen zuerst nur deutsch, Übersetzungen über Weblate.
      expect(typeof lookup(de, helpQuickKey.point(id, 'p1')), `de ${id}.p1`).toBe('string')
    }
  })

  it('builds docs urls per area', () => {
    expect(helpDocsUrl('department', 'materials')).toBe('https://docs.ematchef.ch/de/hilfe/department/materials')
    expect(helpDocsUrl('grossanlass', 'bedarf')).toBe('https://docs.ematchef.ch/de/hilfe/grossanlass/bedarf')
  })

  it('reports pages still without an own quick help (information, not an error)', () => {
    const open = Object.entries(HELP_PAGES).filter(([, p]) => (p.area === 'department' || p.area === 'grossanlass' || p.area === 'account') && !p.topic)
    // eslint-disable-next-line no-console
    console.info(`[help] ${open.length} Department/GA-Seiten ohne eigene Schnellhilfe`)
    expect(open.length).toBeGreaterThanOrEqual(0)
  })
})
