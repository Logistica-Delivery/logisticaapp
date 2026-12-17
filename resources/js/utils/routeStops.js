// Arrêts de l'itinéraire du livreur (écran « Mon itinéraire » et carte « Prochain arrêt » de ses missions)
import { mapsLink } from './format'
import { directionsLink } from './shifts'

const TASKS = { pickup: ['ramasser', 'Ramasser'], delivery: ['livrer', 'Livrer'], return: ['retourner', 'Rendre'] }

/** Ce qu'il y a à faire à cet arrêt : « Ramasser 2 colis · Livrer », chacun avec son icône */
export function stopTasks(stop) {
  return Object.entries(TASKS).map(([type, [icon, verb]]) => {
    const n = stop.orders.filter((o) => o.type === type).length
    return n ? { icon, text: `${verb}${n > 1 ? ` ${n} colis` : ''}` } : null
  }).filter(Boolean)
}

/** Chez qui l'on passe (un nom par personne, même avec plusieurs colis) */
export const stopNames = (stop) => [...new Set(stop.orders.map((o) => o.recipient))].join(', ')

/** Trajet Google Maps vers l'arrêt : sa position quand elle est sûre, sinon son adresse */
export function stopDirections(stop) {
  return stop.precision === 'exact' ? directionsLink(stop.lat, stop.lng) : mapsLink(null, null, `${stop.address || ''} ${stop.zone || ''}`.trim())
}

/** Arrêt de retours chez un même client : l'écran de tous ses colis ; sinon la première mission de l'arrêt */
export function stopLink(stop) {
  const merchants = new Set(stop.orders.map((o) => o.merchant_id))
  if (stop.orders.every((o) => o.type === 'return') && merchants.size === 1 && stop.orders[0].merchant_id) return `/livreur/retour/${stop.orders[0].merchant_id}`
  return `/livreur/missions/${stop.assignment_ids[0]}`
}
