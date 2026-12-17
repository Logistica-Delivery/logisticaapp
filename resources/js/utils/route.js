/**
 * Arrêts de l'itinéraire du livreur, calculés sur le téléphone à partir de ses missions en cours (même ordre que
 * Mon itinéraire : route_position, les missions pas encore placées à la fin). Sert à afficher le numéro d'arrêt d'une
 * mission et le rappel « retour à faire tout près » sur une livraison.
 */

// Rappel « retour tout près » sur une livraison : distance maximale à vol d'oiseau
export const NEARBY_KM = 1

/** Lieu d'une mission : ramassage et retour chez le client, livraison chez le destinataire */
export function missionPlace(m) {
  const p = (m.type === 'delivery' ? m.order?.delivery : m.order?.pickup) || {}
  const lat = p.lat ? Number(p.lat) : null
  const lng = p.lng ? Number(p.lng) : null
  return { lat, lng, address: p.address || '', zone: p.zone_name || '', located: lat !== null && lng !== null }
}

/** Nom de l'arrêt : la boutique (ramassage, retour) ou le destinataire (livraison) */
export function missionName(m) {
  if (m.type === 'delivery') return m.order?.recipient?.name || m.order?.recipient?.phone || m.order?.tracking_code
  return m.order?.merchant?.business_name || m.order?.pickup?.contact_name || m.order?.tracking_code
}

// Même lieu : même position (à une dizaine de mètres près), sinon même adresse dans la même commune
function placeKey(m) {
  const p = missionPlace(m)
  if (p.located) return `l:${p.lat.toFixed(4)},${p.lng.toFixed(4)}`
  return `a:${p.zone}|${p.address}`.toLowerCase().replace(/\s+/g, ' ').trim()
}

/** Distance à vol d'oiseau en km (formule de haversine) */
export function distanceKm(a, b) {
  const rad = (x) => (x * Math.PI) / 180
  const dLat = rad(b.lat - a.lat)
  const dLng = rad(b.lng - a.lng)
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2
  return 6371 * 2 * Math.asin(Math.sqrt(h))
}

/** Arrêts dans l'ordre de passage : un arrêt par lieu (ramassage et retour chez la même boutique : un seul arrêt) */
export function buildStops(missions) {
  const stops = new Map()
  const ordered = missions
    .map((m, index) => ({ m, index }))
    .sort((a, b) => (a.m.route_position ?? Infinity) - (b.m.route_position ?? Infinity) || a.index - b.index)
  for (const { m } of ordered) {
    const key = placeKey(m)
    if (!stops.has(key)) stops.set(key, { key, missions: [], place: missionPlace(m), name: missionName(m) })
    const stop = stops.get(key)
    stop.missions.push(m)
    if (!stop.place.located && missionPlace(m).located) stop.place = missionPlace(m)
  }
  return [...stops.values()]
}

/** Retour à faire à moins de NEARBY_KM d'une livraison : l'arrêt le plus proche, ou null */
export function nearbyReturn(delivery, stops) {
  const here = missionPlace(delivery)
  if (!here.located) return null
  let best = null
  for (const s of stops) {
    if (!s.place.located || !s.missions.some((m) => m.type === 'return')) continue
    const km = distanceKm(here, s.place)
    if (km <= NEARBY_KM && (!best || km < best.km)) best = { stop: s, km }
  }
  return best
}
