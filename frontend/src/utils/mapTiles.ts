import L from 'leaflet'

/** Grundkarten in Web-Mercator, gemeinsam für alle Leaflet-Karten. */
export type MapBaseLayer = 'swisstopo' | 'swissimage' | 'osm'

export const SWISSTOPO_ATTRIBUTION = '&copy; <a href="https://www.swisstopo.admin.ch">swisstopo</a>'
const OSM_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'

/** WMTS-Kacheln von swisstopo; Gitter 3857 = Web-Mercator, 2056 = LV95. */
export function swisstopoWmtsUrl(layerId: string, format: 'jpeg' | 'png' = 'jpeg', grid: '2056' | '3857' = '3857'): string {
  return `https://wmts.geo.admin.ch/1.0.0/${layerId}/default/current/${grid}/{z}/{x}/{y}.${format}`
}

/** maxNativeZoom: echte Kacheln; bis maxZoom skaliert Leaflet die letzte Kachel. */
export const BASE_LAYERS: Record<MapBaseLayer, { url: string; options: L.TileLayerOptions }> = {
  swisstopo: {
    // Nahtlose Landeskarte: wählt je nach Zoom die passende Karte (u. a. 1:25'000).
    url: swisstopoWmtsUrl('ch.swisstopo.pixelkarte-farbe'),
    options: { attribution: SWISSTOPO_ATTRIBUTION, maxNativeZoom: 18, maxZoom: 20, minZoom: 7 },
  },
  swissimage: {
    url: swisstopoWmtsUrl('ch.swisstopo.swissimage'),
    options: { attribution: SWISSTOPO_ATTRIBUTION, maxNativeZoom: 18, maxZoom: 21, minZoom: 7 },
  },
  osm: {
    url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    options: { attribution: OSM_ATTRIBUTION, maxNativeZoom: 19, maxZoom: 19, referrerPolicy: 'origin' },
  },
}

export function createBaseTileLayer(layer: MapBaseLayer, options: L.TileLayerOptions = {}): L.TileLayer {
  const base = BASE_LAYERS[layer]
  return L.tileLayer(base.url, { ...base.options, ...options })
}
