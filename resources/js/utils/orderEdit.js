// Modification d'une course : champs envoyés à PATCH /orders/{id} et leur valeur lue sur la course affichée
import { ref } from 'vue'
import http from '../bootstrap/axios'

// Zones de l'entreprise : chargées une fois, partagées par le panneau et la modification rapide
export const editZones = ref([])
let zonesRequest = null
export function useEditZones() {
  zonesRequest ??= http.get('/zones').then(({ data }) => { editZones.value = data.data }).catch(() => { zonesRequest = null })
  return editZones
}

const READERS = {
  recipient_name: (o) => o.recipient.name,
  recipient_phone: (o) => o.recipient.phone,
  recipient_phone2: (o) => o.recipient.phone2,
  delivery_zone_id: (o) => o.delivery.zone_id,
  delivery_address: (o) => o.delivery.address,
  delivery_landmark: (o) => o.delivery.landmark,
  delivery_lat: (o) => o.delivery.lat,
  delivery_lng: (o) => o.delivery.lng,
  delivery_scheduled_date: (o) => o.delivery.scheduled_date,
  delivery_time_slot: (o) => o.delivery.time_slot,
  pickup_zone_id: (o) => o.pickup.zone_id,
  pickup_address: (o) => o.pickup.address,
  pickup_landmark: (o) => o.pickup.landmark,
  pickup_contact_name: (o) => o.pickup.contact_name,
  pickup_phone: (o) => o.pickup.phone,
  pickup_lat: (o) => o.pickup.lat,
  pickup_lng: (o) => o.pickup.lng,
  merchant_reference: (o) => o.merchant_reference,
  description: (o) => o.package.description,
  package_size: (o) => o.package.size,
  weight_kg: (o) => o.package.weight_kg,
  is_fragile: (o) => !!o.package.is_fragile,
  is_express: (o) => !!o.package.is_express,
  merchant_note: (o) => o.package.merchant_note,
  shipment_type: (o) => o.package.shipment_type,
  shipment_quantity: (o) => o.package.shipment_quantity,
  pli_kind: (o) => o.package.pli_kind,
  declared_value: (o) => o.package.declared_value,
  delivery_delay: (o) => o.package.delivery_delay,
  // Distribution, MAD : décharge à faire signer et à rendre au client
  requires_discharge: (o) => !!o.package.requires_discharge,
  discharge_note: (o) => o.package.discharge_note,
  items_amount: (o) => o.amounts.items_amount,
  fee_payer: (o) => o.amounts.fee_payer,
}

// Champs dont le changement recalcule le prix ou le montant à encaisser
export const PRICE_FIELDS = ['pickup_zone_id', 'delivery_zone_id', 'is_express', 'is_fragile', 'weight_kg', 'shipment_type', 'shipment_quantity', 'delivery_delay', 'items_amount', 'fee_payer', 'merchant_id', 'activity', 'items']

export const TIME_SLOTS = [
  { value: '08-12', label: 'Matin (8h-12h)' },
  { value: '12-16', label: 'Après-midi (12h-16h)' },
  { value: '16-20', label: 'Soir (16h-20h)' },
]

const clean = (v) => (v === '' || v === undefined ? null : v)

/** Valeurs actuelles de la course (toutes, ou seulement les champs demandés) */
export function orderEditValues(order, fields = Object.keys(READERS)) {
  return Object.fromEntries(fields.filter((f) => READERS[f]).map((f) => [f, clean(READERS[f](order))]))
}

/** Champs changés par rapport à la course : seuls ceux-là sont envoyés */
export function orderEditChanges(order, values) {
  const before = orderEditValues(order, Object.keys(values))
  const changes = {}
  for (const [field, raw] of Object.entries(values)) {
    let value = typeof raw === 'string' ? clean(raw.trim()) : clean(raw)
    if (field === 'items_amount') value = Number(value) || 0
    if (field === 'shipment_quantity') value = Math.max(1, Number(value) || 1)
    // Lieu sans quartier choisi : jamais envoyé vide, la course garde son lieu
    if (value === null && ['delivery_zone_id', 'pickup_zone_id'].includes(field)) continue
    const old = before[field]
    if (value === null || old === null ? value !== old : String(value) !== String(old)) changes[field] = value
  }
  return changes
}

/** Champ verrouillé sur cette course : sa raison (après le ramassage, commande d'entrepôt), sinon null */
export const lockedReason = (order, field) => order?.edit?.locked?.[field] ?? null

/** Le compte peut modifier la course : statut encore ouvert, et droit de l'équipe (dispatch) ou du client (création) */
export function canEditOrder(order, auth) {
  if (!order?.edit?.allowed) return false
  return auth.user?.merchant_id ? auth.can('orders.create') : auth.can('orders.dispatch')
}
