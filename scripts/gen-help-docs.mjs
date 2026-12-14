#!/usr/bin/env node
// Erzeugt die Seiten von docs.ematchef.ch aus den App-Texten, in allen Doku-Sprachen (Entscheid PO 2026-12-14: Weg A).
//   node scripts/gen-help-docs.mjs [Pfad zum Repository documentation]   (Standard: ../documentation)
// Quellen: frontend/src/locales/help/<lang>.json (Doku-Seiten, ausführliche Hilfe, Texte der Website; Weblate «Hilfe»)
// und frontend/src/locales/<lang>.json (Kurzhilfe; Weblate «App UI»). Fehlt eine Übersetzung, gilt Deutsch.
// Schreibt <lang>/**/*.md (im Repo documentation nicht eingecheckt) und .vitepress/docs-nav.json.
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const docs = resolve(process.argv[2] || join(root, '..', 'documentation'))
const APP_ORIGIN = process.env.HELP_APP_ORIGIN || 'https://app.ematchef.ch'
const LANGS = ['de', 'en', 'fr', 'it']
/** Ordner je Sprache: Anleitungen und Seitenhilfe, Entwicklung, Projekt. Gleich in .vitepress/lang-paths.mjs. */
const FOLDERS = {
  de: ['hilfe', 'entwicklung', 'projekt'],
  en: ['help', 'development', 'project'],
  fr: ['aide', 'developpement', 'projet'],
  it: ['aiuto', 'sviluppo', 'progetto'],
}
/** Ordner (Index in FOLDERS) je Seitengruppe. */
const GROUP_FOLDER = { start: 0, guides: 0, dev: 1, project: 2 }
/** Frühere Adressen mit übersetztem Dateinamen leiten weiter (Links von aussen). */
const OLD_SLUGS = {
  en: { 'create-activity': 'aktivitaet-anlegen', 'external-loan': 'externe-ausleihe', 'tours-and-help': 'tours-und-hilfe', 'test-environment': 'testumgebung', 'operation-and-costs': 'betrieb-und-kosten' },
  fr: { 'creer-une-activite': 'aktivitaet-anlegen', 'pret-externe': 'externe-ausleihe', 'visites-et-aide': 'tours-und-hilfe', 'environnement-de-test': 'testumgebung', 'connexion-midata': 'midata-login', 'exploitation-et-couts': 'betrieb-und-kosten' },
  it: { 'crea-attivita': 'aktivitaet-anlegen', 'prestito-esterno': 'externe-ausleihe', 'tour-e-guida': 'tours-und-hilfe', 'ambiente-di-test': 'testumgebung', 'accesso-midata': 'midata-login', 'gestione-e-costi': 'betrieb-und-kosten' },
}
/** Feste Bausteine, die im Text als eigene Zeile `[[name]]` stehen (Daten aus dem Seed, nicht übersetzbar). */
const BLOCKS = { 'demo-konten': 'DemoKonten', 'demo-totp': 'DemoTotp' }

const read = (p) => (existsSync(p) ? JSON.parse(readFileSync(p, 'utf8')) : {})
const app = Object.fromEntries(LANGS.map((l) => [l, read(join(root, `frontend/src/locales/${l}.json`))]))
const help = Object.fromEntries(LANGS.map((l) => [l, read(join(root, `frontend/src/locales/help/${l}.json`))]))
/** Menü (Reihenfolge, eingeklappt), legt der Superadmin in der App fest: Ids mit Komma, nicht genannte folgen in Standardreihenfolge. */
const menu = read(join(root, 'frontend/src/config/docsMenu.json'))
const list = (s) => String(s ?? '').split(',').filter(Boolean)
const ordered = (ids, key) => {
  const want = list(menu[key] ?? get(menu, key)).filter((id) => ids.includes(id))
  return [...want, ...ids.filter((id) => !want.includes(id))]
}
const get = (obj, key) => key.split('.').reduce((n, p) => (n && typeof n === 'object' ? n[p] : undefined), obj)
/** Text in der Sprache, sonst Deutsch. */
const tr = (src, lang, key) => {
  const v = get(src[lang], key)
  return typeof v === 'string' && v.trim() ? v : (get(src.de, key) ?? '')
}
const ui = (lang, key) => tr(help, lang, `ui.${key}`)

const gaHelp = readFileSync(join(root, 'frontend/src/config/gaHelp.ts'), 'utf8')
const pagesTs = readFileSync(join(root, 'frontend/src/config/helpPages.ts'), 'utf8')
const deptTopics = pagesTs.match(/DEPARTMENT_HELP_TOPICS = \[([^\]]*)\]/)[1].match(/'([A-Za-z]+)'/g).map((s) => s.slice(1, -1))
const gaTopics = [...gaHelp.matchAll(/id: '([A-Za-z]+)',\s*group: '([a-z]+)'/g)].map((m) => m[1])

const kebab = (id) => id.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`)
const pagePath = (lang, group, id) => (id === 'index' ? `/${lang}/` : `/${lang}/${FOLDERS[lang][GROUP_FOLDER[group] ?? 0]}/${kebab(id)}`)
const fileOf = (url) => join(docs, url.endsWith('/') ? `${url}index.md` : `${url}.md`)
const write = (file, text) => {
  mkdirSync(dirname(file), { recursive: true })
  writeFileSync(file, text)
}
const yaml = (s) => JSON.stringify(String(s))

/**
 * Text aus der App ist Markdown ohne HTML: spitze Klammern ausserhalb von Code werden entschärft (in Code zeigt VitePress sie
 * ohnehin als Text), `v-pre` verhindert Vue-Ausdrücke wie {{ … }}. Bausteinzeilen bleiben ausserhalb von v-pre.
 */
function renderMarkdown(text, lang) {
  const out = []
  let fence = null
  let plain = []
  const flush = () => {
    if (plain.length && plain.some((l) => l.trim())) out.push('::::::: v-pre', ...plain, ':::::::')
    else out.push(...plain)
    plain = []
  }
  for (const line of String(text).split('\n')) {
    const block = !fence && line.trim().match(/^\\?\[\\?\[([a-z-]+)\\?\]\\?\]$/)
    if (block && BLOCKS[block[1]]) {
      flush()
      out.push('', `<${BLOCKS[block[1]]} lang="${lang}" />`, '')
      continue
    }
    const marker = line.match(/^\s*(`{3,}|~{3,})/)
    if (marker && (!fence || marker[1][0] === fence[0])) fence = fence ? null : marker[1]
    plain.push(fence || marker ? line : line.split(/(`+[^`]*`+)/).map((part, i) => (i % 2 ? part : part.replace(/</g, '&lt;'))).join(''))
  }
  flush()
  return out.join('\n')
}

/** Links auf deutsche Seiten zeigen in einer anderen Sprache auf deren Seite (der Text kann deutscher Ersatz sein). */
function localizeLinks(text, lang) {
  if (lang === 'de') return text
  return text.replace(new RegExp(`\\]\\(/de/(${FOLDERS.de.join('|')})/`, 'g'), (_, f) => `](/${lang}/${FOLDERS[lang][FOLDERS.de.indexOf(f)]}/`).replace(/\]\(\/de\/\)/g, `](/${lang}/)`)
}

const shot = (area, id, title, lang) =>
  existsSync(join(docs, 'public/hilfe', area, `${id}.png`))
    ? `\n![${title}: ${ui(lang, 'screenshotAlt')}](/hilfe/${area}/${id}.png)\n`
    : `\n> ${ui(lang, 'screenshotPending')}\n`
const editLink = (target, lang) => `\n---\n\n[${ui(lang, 'edit')}](${APP_ORIGIN}/hilfe-bearbeiten/${target}) (${ui(lang, 'editNote')})\n`
const detailBlock = (area, id, lang) => {
  const text = tr(help, lang, `${area}.${id}`).trim()
  return text ? `\n## ${ui(lang, 'detail')}\n\n${renderMarkdown(localizeLinks(text, lang), lang)}\n` : ''
}
// Kurzhilfe ist Klartext: nur spitze Klammern entschärfen.
const plain = (s) => String(s ?? '').replace(/</g, '&lt;')

// Erzeugte Ordner jedes Mal frisch (entfernte oder umbenannte Seiten verschwinden).
for (const lang of LANGS) rmSync(join(docs, lang), { recursive: true, force: true })

const nav = {}
const groupIds = Object.keys(help.de.pages ?? {})
for (const lang of LANGS) {
  const groups = {}
  // Doku-Seiten (in der App bearbeitbar)
  for (const group of groupIds) {
    const items = []
    for (const id of ordered(Object.keys(help.de.pages[group]), `pages.${group}`)) {
      const key = `pages.${group}.${id}`
      if (!String(get(help.de, `${key}.title`) ?? '').trim()) continue // Deutsch gibt die Seiten vor
      const translated = Boolean(get(help[lang], `${key}.body`))
      const title = tr(help, lang, `${key}.title`)
      const head = group === 'dev' ? 'head:\n  - - meta\n    - name: robots\n      content: noindex, nofollow\n' : ''
      const note = lang !== 'de' && !translated ? `::: info\n${ui(lang, 'untranslated')}\n:::\n\n` : ''
      const url = pagePath(lang, group, id)
      write(fileOf(url), `---\ntitle: ${yaml(title)}\ndescription: ${yaml(tr(help, lang, `${key}.description`))}\n${head}---\n\n# ${plain(title)}\n\n${note}${renderMarkdown(localizeLinks(tr(help, lang, `${key}.body`), lang), lang)}\n${editLink(`seiten/${group}-${id}`, lang)}`)
      items.push({ text: title, link: url })
    }
    if (items.length) groups[group] = { text: tr(help, lang, `groups.${group}`) || group, items }
  }

  // Seitenhilfe (Kurzhilfe aus der App + ausführlicher Teil)
  const base = `/${lang}/${FOLDERS[lang][0]}`
  const dept = []
  for (const id of ordered(deptTopics, 'pages.department')) {
    const t = (k) => tr(app, lang, `help.quick.topics.${id}.${k}`)
    const title = t('title')
    if (!title) continue
    const points = Object.keys(get(app.de, `help.quick.topics.${id}`) ?? {}).filter((k) => /^p\d+$/.test(k) && t(k)).sort((a, b) => a.slice(1) - b.slice(1))
    write(join(docs, `${base}/department/${id}.md`), `---\ntitle: ${yaml(title)}\ndescription: ${yaml(t('summary'))}\n---\n\n# ${plain(title)}\n\n${plain(t('summary'))}\n\n## ${ui(lang, 'essentials')}\n\n${points.map((k) => `- ${plain(t(k))}`).join('\n')}\n${shot('department', id, plain(title), lang)}${detailBlock('department', id, lang)}${editLink(`department/${id}`, lang)}`)
    dept.push({ text: title, link: `${base}/department/${id}` })
  }
  const ga = []
  for (const id of ordered(gaTopics, 'pages.grossanlass')) {
    const t = (k) => tr(app, lang, `grossanlass.help.topics.${id}.${k}`)
    const title = t('title')
    if (!title) continue
    const faq = Object.keys(get(app.de, `grossanlass.help.topics.${id}.faq`) ?? {})
      .filter((f) => t(`faq.${f}.q`))
      .map((f) => `### ${plain(t(`faq.${f}.q`))}\n\n${plain(t(`faq.${f}.a`))}\n`)
      .join('\n')
    write(join(docs, `${base}/grossanlass/${id}.md`), `---\ntitle: ${yaml(title)}\ndescription: ${yaml(t('summary'))}\n---\n\n# ${plain(title)}\n\n${plain(t('summary'))}\n${shot('grossanlass', id, plain(title), lang)}${faq ? `\n## ${ui(lang, 'faq')}\n\n${faq}` : ''}${detailBlock('grossanlass', id, lang)}${editLink(`grossanlass/${id}`, lang)}`)
    ga.push({ text: title, link: `${base}/grossanlass/${id}` })
  }
  const index = (title, intro, items) => `---\ntitle: ${yaml(title)}\n---\n\n# ${plain(title)}\n\n${plain(intro)}\n\n${items.map((i) => `- [${plain(i.text)}](${i.link})`).join('\n')}\n`
  write(join(docs, `${base}/department/index.md`), index(ui(lang, 'deptTitle'), ui(lang, 'deptIntro'), dept))
  write(join(docs, `${base}/grossanlass/index.md`), index(ui(lang, 'gaTitle'), ui(lang, 'gaIntro'), ga))
  groups.department = { text: ui(lang, 'deptTitle'), items: [{ text: ui(lang, 'overview'), link: `${base}/department/` }, ...dept] }
  groups.grossanlass = { text: ui(lang, 'gaTitle'), items: [{ text: ui(lang, 'overview'), link: `${base}/grossanlass/` }, ...ga] }
  const collapsed = list(menu.collapsed)
  const sidebar = ordered(Object.keys(groups), 'groups').map((id) => ({ ...groups[id], ...(collapsed.includes(id) ? { collapsed: true } : {}) }))

  // Weiterleitungen von früheren Adressen
  for (const [old, slug] of Object.entries(OLD_SLUGS[lang] ?? {})) {
    for (const folder of FOLDERS[lang]) {
      const target = `/${lang}/${folder}/${slug}`
      if (!existsSync(fileOf(target)) || existsSync(fileOf(`/${lang}/${folder}/${old}`))) continue
      write(fileOf(`/${lang}/${folder}/${old}`), `---\ntitle: ${yaml(slug)}\nsidebar: false\nhead:\n  - - meta\n    - http-equiv: refresh\n      content: 0; url=${target}\n  - - meta\n    - name: robots\n      content: noindex\n---\n\n[${target}](${target})\n`)
    }
  }
  nav[lang] = { siteTitle: ui(lang, 'siteTitle'), sidebar }
}
write(join(docs, '.vitepress/docs-nav.json'), JSON.stringify(nav, null, 2) + '\n')
console.log(`Doku erzeugt: ${LANGS.map((l) => `${l} ${nav[l].sidebar.reduce((n, g) => n + g.items.length, 0)} Seiten`).join(', ')} -> ${docs}`)
