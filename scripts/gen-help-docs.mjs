#!/usr/bin/env node
// Erzeugt die Seitenhilfe für docs.ematchef.ch aus den App-Texten (eine Quelle: frontend/src/locales/de.json).
//   node scripts/gen-help-docs.mjs [Pfad zum Repository documentation]   (Standard: ../documentation)
// Schreibt nur lokal: de/hilfe/department|grossanlass/*.md und .vitepress/help-sidebar.json. Nie pushen ohne Freigabe.
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const docs = resolve(process.argv[2] || join(root, '..', 'documentation'))
const de = JSON.parse(readFileSync(join(root, 'frontend/src/locales/de.json'), 'utf8'))
// Ausführlicher Teil je Thema (in der App bearbeitbar, Übersetzung über Weblate); fehlt er, steht nur die Kurzfassung da.
const detail = JSON.parse(readFileSync(join(root, 'frontend/src/locales/help/de.json'), 'utf8'))
const APP_ORIGIN = process.env.HELP_APP_ORIGIN || 'https://app.ematchef.ch'
const gaHelp = readFileSync(join(root, 'frontend/src/config/gaHelp.ts'), 'utf8')
const pages = readFileSync(join(root, 'frontend/src/config/helpPages.ts'), 'utf8')

const deptTopics = [...pages.matchAll(/DEPARTMENT_HELP_TOPICS = \[([^\]]*)\]/g)][0][1].match(/'([A-Za-z]+)'/g).map((s) => s.slice(1, -1))
const gaTopics = [...gaHelp.matchAll(/id: '([A-Za-z]+)',\s*group: '([a-z]+)'/g)].map((m) => ({ id: m[1], group: m[2] }))

const shot = (area, id, title) => (existsSync(join(docs, 'public/hilfe', area, `${id}.png`)) ? `\n![Seite «${title}» mit Demo-Daten](/hilfe/${area}/${id}.png)\n` : '\n> Screenshot folgt (entsteht am Schluss mit den Demo-Daten).\n')
const write = (file, text) => {
  mkdirSync(dirname(file), { recursive: true })
  writeFileSync(file, text)
}
const esc = (s) => JSON.stringify(String(s))
// Texte sind in der App bearbeitbar: spitze Klammern entschärfen, damit nie HTML in die Seite gelangt.
const safe = (node) => (typeof node === 'string' ? node.replace(/</g, '&lt;') : node && typeof node === 'object' ? Object.fromEntries(Object.entries(node).map(([k, v]) => [k, safe(v)])) : node)
// Text aus der App ist Markdown ohne HTML: Tags werden entschärft, v-pre verhindert Vue-Ausdrücke im Text.
const detailBlock = (area, id) => {
  const text = String(detail?.[area]?.[id] ?? '').trim()
  return text ? `\n## Ausführlich\n\n::: v-pre\n${text.replace(/</g, '&lt;')}\n:::\n` : ''
}
const editLink = (area, id) => `\n---\n\n[Diese Hilfe bearbeiten](${APP_ORIGIN}/hilfe-bearbeiten/${area}/${id}) (Anmeldung mit dem Recht «Hilfe bearbeiten»)\n`

// Punkte p1, p2, … (in der App hinzufüg- und entfernbar), nach Nummer.
const points = (t) => Object.keys(t).filter((k) => /^p\d+$/.test(k) && t[k]).sort((a, b) => a.slice(1) - b.slice(1)).map((k) => `- ${t[k]}`).join('\n')

const sidebar = { department: [], grossanlass: [] }

for (const id of deptTopics) {
  const t = safe(de.help.quick.topics[id])
  write(join(docs, 'de/hilfe/department', `${id}.md`), `---\ntitle: ${esc(t.title)}\ndescription: ${esc(t.summary)}\n---\n\n# ${t.title}\n\n${t.summary}\n\n## Das Wichtigste\n\n${points(t)}\n${shot('department', id, t.title)}${detailBlock('department', id)}${editLink('department', id)}`)
  sidebar.department.push({ text: t.title, link: `/de/hilfe/department/${id}` })
}

for (const { id } of gaTopics) {
  const t = safe(de.grossanlass.help.topics[id])
  if (!t) continue
  const faq = Object.values(t.faq || {}).filter((f) => f.q).map((f) => `### ${f.q}\n\n${f.a}\n`).join('\n')
  write(join(docs, 'de/hilfe/grossanlass', `${id}.md`), `---\ntitle: ${esc(t.title)}\ndescription: ${esc(t.summary)}\n---\n\n# ${t.title}\n\n${t.summary}\n${shot('grossanlass', id, t.title)}${faq ? `\n## Häufige Fragen\n\n${faq}` : ''}${detailBlock('grossanlass', id)}${editLink('grossanlass', id)}`)
  sidebar.grossanlass.push({ text: t.title, link: `/de/hilfe/grossanlass/${id}` })
}

const index = (title, intro, items) => `---\ntitle: ${esc(title)}\n---\n\n# ${title}\n\n${intro}\n\n${items.map((i) => `- [${i.text}](${i.link})`).join('\n')}\n`
write(join(docs, 'de/hilfe/department/index.md'), index('Seitenhilfe Department', 'Zu jeder Seite im Department eine kurze Anleitung, in der Reihenfolge der Seitenleiste.', sidebar.department))
write(join(docs, 'de/hilfe/grossanlass/index.md'), index('Seitenhilfe Grossanlass', 'Zu jeder Seite im Grossanlass eine kurze Anleitung. Seiten ohne eigenes Kapitel folgen mit dem Ausbau der Hilfe.', sidebar.grossanlass))
write(join(docs, '.vitepress/help-sidebar.json'), JSON.stringify([
  { text: 'Seitenhilfe Department', collapsed: true, items: [{ text: 'Übersicht', link: '/de/hilfe/department/' }, ...sidebar.department] },
  { text: 'Seitenhilfe Grossanlass', collapsed: true, items: [{ text: 'Übersicht', link: '/de/hilfe/grossanlass/' }, ...sidebar.grossanlass] },
], null, 2) + '\n')
console.log(`Department: ${sidebar.department.length} Seiten, Grossanlass: ${sidebar.grossanlass.length} Seiten -> ${docs}`)
