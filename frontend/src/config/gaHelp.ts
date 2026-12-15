/**
 * Registry der Grossanlass-Hilfe (GA). Kapitel hängen an stabilen Routennamen; die Texte liegen in vue-i18n
 * unter `grossanlass.help.topics.<id>.*` (Varianten und Fallback über die bestehende Locale-Kette).
 *
 * Strikt getrennt von der Department-Hilfe (`help/*`): nur in einem Grossanlass-Department und nur auf
 * GA-Seiten wird die GA-Hilfe angeboten. Alle anderen Seiten behalten die bisherige Hilfe.
 */

export type GaHelpGroup = 'start' | 'setup' | 'planning' | 'procurement' | 'material' | 'guest'

export type GaHelpTopic = {
  id: string
  group: GaHelpGroup
  /** Routen, die dieses Kapitel als Seitenhilfe öffnen; die erste ist das Ziel von «Seite öffnen». */
  routeNames: readonly string[]
}

/** Kapitel für Seiten ohne eigenes Kapitel (GA-Seiten, die noch nicht beschrieben sind). */
export const GA_HELP_FALLBACK_TOPIC = 'overview'

/** Route der ausführlichen GA-Hilfe (öffnet nie die Kontexthilfe). */
export const GA_HELP_PAGE_ROUTE = 'GrossanlassHilfe'

export const GA_HELP_GROUPS: readonly GaHelpGroup[] = [
  'start',
  'setup',
  'planning',
  'procurement',
  'material',
  'guest',
]

export const GA_HELP_TOPICS: readonly GaHelpTopic[] = [
  { id: 'overview', group: 'start', routeNames: ['Dashboard'] },
  {
    id: 'stammdaten',
    group: 'setup',
    routeNames: ['GrossanlassPlanungStammdaten'],
  },
  { id: 'ressorts', group: 'setup', routeNames: ['GrossanlassRessorts'] },
  {
    id: 'standorte',
    group: 'setup',
    routeNames: ['GrossanlassEinstellungenStandorte'],
  },
  {
    id: 'kategorien',
    group: 'setup',
    routeNames: ['GrossanlassEinstellungenKategorien'],
  },
  {
    id: 'anfragenEmail',
    group: 'setup',
    routeNames: ['GrossanlassEinstellungenAnfragenEmail'],
  },
  {
    id: 'teilnehmer',
    group: 'setup',
    routeNames: ['GrossanlassPlanungStruktur'],
  },
  {
    id: 'freigabe',
    group: 'setup',
    routeNames: ['GrossanlassPlanungFreigabe'],
  },
  {
    id: 'wuensche',
    group: 'planning',
    routeNames: ['GrossanlassPlanungWuensche'],
  },
  { id: 'bauauftraege', group: 'planning', routeNames: ['GrossanlassPlanungAuftraege'] },
  { id: 'meinRessort', group: 'planning', routeNames: ['GrossanlassMeinRessort'] },
  {
    id: 'bedarf',
    group: 'procurement',
    routeNames: ['GrossanlassBeschaffungBedarf'],
  },
  { id: 'anfragen', group: 'procurement', routeNames: ['GrossanlassBeschaffungAnfragen'] },
  { id: 'offerten', group: 'procurement', routeNames: ['GrossanlassBeschaffungOfferten'] },
  { id: 'zusagen', group: 'procurement', routeNames: ['GrossanlassBeschaffungZusagen'] },
  {
    id: 'bestellungen',
    group: 'procurement',
    routeNames: ['GrossanlassBeschaffungBestellungen'],
  },
  { id: 'kosten', group: 'procurement', routeNames: ['GrossanlassKosten'] },
  { id: 'helferpool', group: 'planning', routeNames: ['GrossanlassHelferpool'] },
  { id: 'wareneingang', group: 'material', routeNames: ['GrossanlassMaterialWareneingang'] },
  { id: 'planungsuebersicht', group: 'planning', routeNames: ['GrossanlassPlanung', 'GrossanlassPlanungBelegung', 'GrossanlassPlanungKonflikte', 'GrossanlassRoundDetail'] },
  { id: 'aufgaben', group: 'planning', routeNames: ['TasksGaMaster', 'TasksGaMine'] },
  { id: 'einsaetze', group: 'planning', routeNames: ['GrossanlassMeineEinsaetze', 'GrossanlassHelferauftragPrint'] },
  { id: 'dispatch', group: 'material', routeNames: ['GrossanlassLogistikDisposition', 'GrossanlassLogistik', 'GrossanlassPlanungTransporte'] },
  { id: 'vehicles', group: 'material', routeNames: ['GrossanlassFahrzeugeWuensche', 'GrossanlassFahrzeugWuensche', 'GrossanlassFahrzeugeFuhrpark', 'GrossanlassFahrzeugArtikel'] },
  { id: 'materialflow', group: 'material', routeNames: ['GrossanlassMaterialAusgabe', 'GrossanlassMaterialPack', 'GrossanlassMaterialWeiterverkauf', 'GrossanlassMaterialRueckbau', 'GrossanlassMaterial', 'GrossanlassMaterials', 'GrossanlassMaterialsLeihweise', 'GrossanlassMaterialsGaeste', 'GrossanlassMaterialsJs', 'GrossanlassMaterialsArtikel', 'GrossanlassAbteilungsmat'] },
  { id: 'werkstatt', group: 'material', routeNames: ['GrossanlassWerkstatt'] },
  { id: 'displays', group: 'setup', routeNames: ['GrossanlassDisplays', 'GrossanlassDisplayLayoutEditor', 'GrossanlassDisplaysDemo', 'GrossanlassDisplayDemo'] },
  { id: 'shop', group: 'material', routeNames: ['GrossanlassMaterialShop'] },
  { id: 'abschluss', group: 'procurement', routeNames: ['GrossanlassAbschluss'] },
  { id: 'gastVorschau', group: 'guest', routeNames: ['GrossanlassGastVorschau'] },
]

const TOPIC_BY_ID = new Map(GA_HELP_TOPICS.map((topic) => [topic.id, topic]))
const TOPIC_BY_ROUTE = new Map<string, string>(
  GA_HELP_TOPICS.flatMap((topic) => topic.routeNames.map((name) => [name, topic.id] as const)),
)

export function gaHelpTopic(id: string | null | undefined): GaHelpTopic | null {
  return id ? (TOPIC_BY_ID.get(id) ?? null) : null
}

/**
 * Kapitel der aktuellen Seite. `null` = keine GA-Seite, die bisherige Department-Hilfe bleibt zuständig.
 * GA-Seiten (Routenname `Grossanlass…`) ohne eigenes Kapitel erhalten den Überblick.
 */
export function gaHelpTopicIdForRoute(routeName: string | symbol | null | undefined): string | null {
  if (typeof routeName !== 'string' || routeName === GA_HELP_PAGE_ROUTE) return null
  const own = TOPIC_BY_ROUTE.get(routeName)
  if (own) return own
  return routeName.startsWith('Grossanlass') ? GA_HELP_FALLBACK_TOPIC : null
}

export function gaHelpTopicsByGroup(group: GaHelpGroup): GaHelpTopic[] {
  return GA_HELP_TOPICS.filter((topic) => topic.group === group)
}

export const gaHelpKey = {
  title: (id: string) => `grossanlass.help.topics.${id}.title`,
  summary: (id: string) => `grossanlass.help.topics.${id}.summary`,
  question: (id: string, faqId: string) => `grossanlass.help.topics.${id}.faq.${faqId}.q`,
  answer: (id: string, faqId: string) => `grossanlass.help.topics.${id}.faq.${faqId}.a`,
  field: (id: string) => `grossanlass.help.fields.${id}`,
}
