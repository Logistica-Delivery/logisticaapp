<template>
  <ol class="relative border-l-2 border-slate-200 ml-2 space-y-4">
    <li v-for="event in events" :key="event.id" class="ml-4">
      <span :class="['absolute -left-[7px] mt-1.5 h-3 w-3 rounded-full', dot(event)]" />
      <div class="flex flex-wrap items-baseline gap-x-2">
        <span class="font-medium text-sm">{{ title(event) }}</span>
        <StatusBadge v-if="event.to_status && event.type !== 'created'" :status="event.to_status" :label="event.to_status_label" />
        <span v-if="!event.visible_to_merchant" class="text-xs rounded bg-slate-100 px-1.5 text-slate-600">interne</span>
      </div>
      <p class="text-xs text-slate-600">
        {{ dateTime(event.created_at) }} · {{ event.actor_name || 'Système' }}<span v-if="event.actor_role"> ({{ ROLE_LABELS[event.actor_role] || event.actor_role }})</span><span v-if="event.meta?.channel" class="text-indigo-700"> · via {{ event.meta.channel }}</span>
        <a v-if="event.lat && event.lng" :href="mapsLink(event.lat, event.lng)" target="_blank" class="ml-1 text-blue-600"><Icone nom="adresse" taille="petite" class="inline align-text-bottom" /> position</a>
      </p>
      <!-- Événement « information » choisi dans la liste par le livreur : la course continue -->
      <p v-if="event.incident_reason && event.type === 'note'" class="text-sm font-medium text-slate-800">{{ event.incident_reason.label }}</p>
      <p v-else-if="event.incident_reason" class="text-sm text-red-700">Motif : {{ event.incident_reason.label }}</p>
      <!-- Échec avec une date : report demandé par le livreur, à valider -->
      <p v-if="event.rescheduled_to && event.type === 'incident' && event.to_status !== 'rescheduled'" class="text-sm text-orange-700">Report demandé au {{ date(event.rescheduled_to) }} (à valider)</p>
      <p v-else-if="event.rescheduled_to" class="text-sm text-orange-700">Reporté au {{ date(event.rescheduled_to) }}</p>
      <p v-if="event.meta?.courier_name" class="text-sm text-slate-700">{{ event.meta.type_label }} → {{ event.meta.courier_name }}</p>
      <p v-if="event.meta?.collected_amount !== undefined" class="text-sm text-slate-700">Encaissé : {{ money(event.meta.collected_amount) }}</p>
      <p v-if="event.meta?.pickup_check" class="text-xs text-slate-600"><Icone :nom="event.meta.pickup_check === 'scan' ? 'scanner' : 'clavier'" taille="petite" class="inline align-text-bottom" /> {{ event.meta.pickup_check === 'scan' ? 'Étiquette scannée à la collecte' : 'Code du colis tapé à la main à la collecte' }}</p>
      <p v-if="event.meta?.offline" class="text-xs text-sky-700"><Icone nom="hors-ligne" taille="petite" class="inline align-text-bottom" /> Fait hors connexion, envoyé au retour du réseau</p>
      <!-- Modifications en clair (libellé, ancienne et nouvelle valeur) ; anciens événements : nom des champs -->
      <ul v-if="event.meta?.changes_text?.length" class="text-xs text-slate-600 list-disc ml-4">
        <li v-for="c in event.meta.changes_text" :key="c.field">
          <span class="font-medium text-slate-700">{{ c.label }}</span> :
          <template v-if="c.from !== null"><s>{{ c.from }}</s> → </template>{{ c.to ?? 'retiré' }}
        </li>
      </ul>
      <ul v-else-if="event.meta?.changes && !event.meta?.changes_text" class="text-xs text-slate-600 list-disc ml-4">
        <li v-for="(change, field) in event.meta.changes" :key="field">{{ field }} : {{ change.from ?? '—' }} → {{ change.to ?? '—' }}</li>
      </ul>
      <p v-if="event.note" class="text-sm bg-slate-50 rounded px-2 py-1 mt-1 whitespace-pre-line">{{ event.note }}</p>
      <div v-if="event.attachments?.length" class="flex flex-wrap gap-x-3 gap-y-1 mt-1">
        <template v-for="a in event.attachments" :key="a.id">
          <button class="text-sm text-blue-600 underline" @click="openAttachment(a.url)"><Icone :nom="a.type?.startsWith('signature') ? 'signature' : a.scan?.scanned ? 'document' : 'photo'" taille="petite" class="inline align-text-bottom" /> {{ a.type?.startsWith('signature') ? 'Voir la signature' : a.scan?.scanned ? 'Voir le document' : 'Voir la photo' }}</button>
          <!-- Photo d'origine, avant le scanner (équipe) -->
          <button v-if="a.original_url" class="text-sm text-slate-600 underline" @click="openAttachment(a.original_url)">Voir l'original</button>
          <a v-if="a.taken_where" :href="`https://www.google.com/maps?q=${a.taken_where.lat},${a.taken_where.lng}`" target="_blank" rel="noopener" class="text-sm text-slate-600 underline">
            <Icone nom="adresse" taille="petite" class="inline align-text-bottom" /> Lieu de la photo<template v-if="a.taken_where.accuracy"> (à {{ a.taken_where.accuracy }} m près)</template>
          </a>
          <span v-if="a.scan?.overridden" class="text-xs text-amber-700"><Icone nom="alerte" taille="petite" class="inline align-text-bottom" /> envoyée malgré le contrôle de qualité</span>
        </template>
      </div>
    </li>
  </ol>
</template>

<script setup>
import Icone from './ui/Icone.vue'
import StatusBadge from './StatusBadge.vue'
import http from '../bootstrap/axios'
import { date, dateTime, EVENT_LABELS, mapsLink, money, ROLE_LABELS } from '../utils/format'

defineProps({ events: { type: Array, default: () => [] } })

function title(event) {
  if (event.type === 'status_changed') return event.to_status_label
  return EVENT_LABELS[event.type] || event.type
}

function dot(event) {
  if (event.type === 'incident') return 'bg-red-500'
  if (event.to_status === 'delivered') return 'bg-emerald-500'
  if (event.type === 'note') return 'bg-amber-400'
  return 'bg-slate-400'
}

// Les photos sont protégées : on les charge avec le jeton puis on les ouvre
async function openAttachment(url) {
  const { data } = await http.get(url.replace(/^\/api\/v1/, ''), { responseType: 'blob' })
  window.open(URL.createObjectURL(data), '_blank')
}
</script>
