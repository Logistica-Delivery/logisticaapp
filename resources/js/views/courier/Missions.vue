<template>
  <div class="space-y-4">
    <!-- Pointage d'arrivée sur le lieu de début : met en service (une fois pointé, l'heure passe dans « Avant de partir ») -->
    <ShiftCard compact @clocked="clocked" @loaded="shift = $event" />

    <!-- Avant de partir : une ligne par chose à faire ou à savoir (pointage, véhicule, signalements, retours, consignes) -->
    <section v-if="todo.length" class="m-card overflow-hidden" aria-labelledby="avant-de-partir">
      <h2 id="avant-de-partir" class="px-4 pt-3 pb-1 text-[13px] font-semibold text-slate-600">Avant de partir</h2>
      <component
        :is="line.to ? RouterLink : 'div'"
        v-for="line in todo"
        :key="line.key"
        v-bind="line.to ? { to: line.to } : {}"
        :class="['flex items-center gap-3 border-t border-slate-200 px-4 py-2.5', line.to ? 'tap active:bg-slate-50' : '']"
      >
        <span :class="['grid h-9 w-9 shrink-0 place-items-center rounded-xl', TONE_ICON[line.tone]]"><Icone :nom="line.icon" /></span>
        <span class="min-w-0 flex-1">
          <span class="block font-semibold leading-snug">{{ line.title }}</span>
          <span v-if="line.text" class="block text-sm text-slate-600">{{ line.text }}</span>
        </span>
        <Icone v-if="line.to" nom="ouvrir" class="text-slate-500" />
      </component>
    </section>
    <FieldEventSheet :open="reporting" @close="reporting = false" @sent="fieldEventSent" />

    <InstallBanner app="livreur" />

    <!-- Invitation à activer les notifications push -->
    <div v-if="showPushInvite" class="space-y-2 rounded-2xl bg-amber-50 p-4 ring-1 ring-amber-200">
      <p class="flex items-center gap-2 font-semibold text-amber-900"><Icone nom="notifications" />Soyez prévenu même téléphone en veille</p>
      <p class="text-sm text-amber-900">Nouvelles missions et consignes de l'agence, sans garder l'application ouverte.</p>
      <p v-if="push.error" class="text-sm text-red-700">{{ push.error }}</p>
      <div class="flex gap-2">
        <button type="button" class="m-btn-primary py-2" :disabled="push.busy" @click="enablePush">Activer les notifications</button>
        <button type="button" class="m-btn-secondary w-auto px-4 py-2" @click="dismissPushInvite">Plus tard</button>
      </div>
    </div>

    <!-- À verser -->
    <RouterLink v-if="wallet && wallet.cash_in_hand !== 0" to="/livreur/caisse" class="tap m-card flex items-center gap-3 p-4 active:bg-slate-50">
      <Icone nom="encaissement" class="text-slate-600" />
      <span class="flex-1 text-slate-700">{{ wallet.cash_in_hand > 0 ? 'À verser à la caisse' : 'La caisse vous doit' }}</span>
      <span class="text-lg font-bold tabular-nums">{{ money(Math.abs(wallet.cash_in_hand)) }}</span>
    </RouterLink>

    <!-- Prochain arrêt de l'itinéraire organisé : où aller maintenant, sans ouvrir l'itinéraire entre deux arrêts -->
    <div v-if="nextStop" class="m-card overflow-hidden">
      <RouterLink :to="nextLink" class="tap flex items-start gap-3 p-4 active:bg-slate-50">
        <span :class="['grid h-11 w-11 shrink-0 place-items-center rounded-full text-lg font-bold text-white', nextStop.is_express ? 'bg-red-600' : 'bg-[var(--app-color)]']" :aria-label="`Arrêt ${nextStop.number}`">{{ nextStop.number }}</span>
        <span class="min-w-0 flex-1">
          <span class="block text-xs font-bold uppercase tracking-wide text-slate-600">Prochain arrêt<template v-if="stopsLeft.length > 1"> · {{ stopsLeft.length - 1 }} ensuite</template></span>
          <span class="block truncate text-[17px] font-bold">{{ stopNames(nextStop) }}</span>
          <span class="block text-sm font-medium text-slate-800"><template v-for="(t, k) in stopTasks(nextStop)" :key="t.icon"><template v-if="k"> · </template><Icone :nom="t.icon" taille="petite" class="inline" /> {{ t.text }}</template></span>
          <span class="block truncate text-sm text-slate-600"><Icone nom="adresse" taille="petite" class="inline" /> {{ nextStop.zone }}<template v-if="nextStop.address"> · {{ nextStop.address }}</template></span>
          <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
            <span v-if="nextStop.is_express" class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-700"><Icone nom="rapide" taille="petite" />Express</span>
            <span v-if="nextStop.in_progress" class="rounded-full bg-indigo-100 px-2 py-0.5 font-semibold text-indigo-800">En route</span>
            <span v-if="nextStop.inserted" class="rounded-full bg-sky-100 px-2 py-0.5 text-sky-800">Nouvel arrêt</span>
            <span v-if="nextMeters !== null" class="text-slate-600">à {{ meters(nextMeters) }} à vol d'oiseau</span>
          </span>
        </span>
        <Icone nom="ouvrir" taille="grande" class="text-slate-400" />
      </RouterLink>
      <div class="grid grid-cols-2 gap-2 px-4 pb-4">
        <a v-if="stopDirections(nextStop)" :href="stopDirections(nextStop)" target="_blank" rel="noopener" class="m-btn-primary py-3"><Icone nom="trajet" />Y aller</a>
        <RouterLink to="/livreur/itineraire" :class="['m-btn-secondary py-3', stopDirections(nextStop) ? '' : 'col-span-2']"><Icone nom="itineraire" />Itinéraire</RouterLink>
      </div>
      <!-- Arrêt fait avant un autre qui le précédait : réorganiser la suite est proposé -->
      <RouterLink v-if="route.off_route" to="/livreur/itineraire" class="tap block bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 active:bg-amber-100">
        Vous n'avez pas suivi l'ordre prévu : réorganiser la suite depuis votre position →
      </RouterLink>
    </div>

    <!-- Mon itinéraire : tous les arrêts dans l'ordre (ramassages, livraisons, retours), sur son écran -->
    <RouterLink v-else-if="missions.length" to="/livreur/itineraire" class="tap flex items-center gap-3 rounded-2xl bg-[var(--app-color)] p-4 text-white shadow-md active:opacity-90">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/20" aria-hidden="true"><Icone nom="itineraire" taille="grande" /></span>
      <span class="min-w-0 flex-1">
        <span class="block text-[17px] font-bold">Mon itinéraire</span>
        <span class="block truncate text-sm text-white/90">{{ nextStopText }}</span>
      </span>
      <Icone nom="ouvrir" taille="grande" />
    </RouterLink>

    <!-- À ramasser (ou à collecter), à livrer, à retourner : trois grandes tuiles -->
    <div class="grid grid-cols-3 gap-2" role="tablist" aria-label="Missions">
      <button
        v-for="t in tabs" :key="t.value" type="button" role="tab" :aria-selected="tab === t.value"
        :class="['tap flex min-h-[104px] flex-col items-center justify-center gap-1.5 rounded-2xl border-2 bg-white px-1 shadow-sm', tab === t.value ? 'border-[var(--app-color)]' : 'border-transparent']"
        @click="tab = t.value"
      >
        <span :class="['grid h-11 w-11 place-items-center rounded-full', TONE_ICON[t.tone]]"><Icone :nom="t.icon" taille="grande" /></span>
        <span :class="['whitespace-nowrap text-[15px] leading-tight', tab === t.value ? 'font-bold text-[var(--app-color)]' : 'font-semibold text-slate-900']">{{ t.label }}</span>
        <span :class="['text-[13px]', count(t.value) ? 'font-semibold text-slate-700' : 'text-slate-600']">{{ count(t.value) }} à faire</span>
      </button>
    </div>

    <!-- Sous-onglets de la tuile choisie : à faire, faits aujourd'hui, échecs du jour -->
    <div class="m-card grid overflow-hidden" :style="{ gridTemplateColumns: `repeat(${subTabs.length}, minmax(0, 1fr))` }" role="tablist" :aria-label="tabs.find((t) => t.value === tab).label">
      <button
        v-for="s in subTabs"
        :key="s.value"
        type="button"
        role="tab"
        :aria-selected="sub[tab] === s.value"
        :class="['tap flex min-h-[48px] items-center justify-center gap-1.5 border-b-[3px] px-1 py-1.5 text-center text-sm leading-tight', sub[tab] === s.value ? 'border-[var(--app-color)] font-bold text-[var(--app-color)]' : 'border-transparent font-medium text-slate-600']"
        @click="sub[tab] = s.value"
      >
        {{ s.label }}
        <span :class="['min-w-5 rounded-full px-1.5 text-[13px] font-bold leading-[18px] tabular-nums', sub[tab] === s.value ? 'bg-[var(--app-color)] text-white' : 'bg-slate-100 text-slate-700']">{{ s.count }}</span>
      </button>
    </div>

    <p v-if="stale" class="flex items-center gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
      <Icone nom="hors-ligne" />Hors ligne : voici vos missions telles qu'elles étaient à la dernière connexion.
    </p>

    <p v-if="loading" class="py-8 text-center text-slate-600">Chargement…</p>
    <div v-else-if="error && !missions.length" class="space-y-3 py-8 text-center">
      <p class="text-slate-600">{{ error }}</p>
      <button class="m-btn m-btn-secondary" @click="load">Réessayer</button>
    </div>
    <template v-else>
      <p class="px-1 text-[13px] text-slate-600">{{ summary }}</p>
      <EmptyState v-if="!cards.length" :icon="sub[tab] === 'failed' ? 'echec' : 'livre'" :title="emptyTitle" text="La liste se met à jour toute seule." />

      <!-- Plusieurs colis chez la même boutique : une seule mission ; retours d'un même client : une seule carte ;
           livraisons d'un même lot à la suite -->
      <template v-for="c in cards" :key="c.key">
        <p v-if="c.lotHeader" class="px-1 pt-1 text-[13px] font-semibold text-slate-600">Lot · {{ c.lotHeader.name }} ({{ c.lotHeader.count }})</p>
        <component
          :is="c.link ? RouterLink : 'div'"
          v-bind="c.link ? { to: c.link } : {}"
          :class="['m-card block p-4', c.link ? 'active:bg-slate-50' : '']"
        >
          <div class="flex items-start gap-3">
            <span :class="['grid h-11 w-11 shrink-0 place-items-center rounded-xl', TONE_ICON[c.tone]]"><Icone :nom="c.icon" taille="grande" /></span>
            <div class="min-w-0 flex-1">
              <div class="flex justify-between gap-2">
                <p class="truncate font-semibold">{{ c.title }}</p>
                <span v-if="c.cod" class="whitespace-nowrap font-bold tabular-nums">{{ money(c.cod) }}</span>
              </div>
              <!-- Livraison : téléphone du destinataire, bien visible sous son nom -->
              <p v-if="c.phone" class="mt-0.5 flex items-center gap-1 text-sm font-semibold tabular-nums text-slate-900"><Icone nom="appeler" taille="petite" />{{ c.phone }}</p>
              <!-- Livraison : le client (boutique, client MAD ou distribution) -->
              <p v-if="c.client" class="mt-0.5 flex items-center gap-1 truncate text-sm text-slate-600"><Icone nom="marchand" taille="petite" /><span class="truncate">{{ c.client }}</span></p>
              <p class="mt-0.5 flex items-center gap-1 truncate text-sm text-slate-600"><Icone nom="adresse" taille="petite" /><span class="truncate">{{ c.place }}</span></p>
              <!-- Ramassage, retour : par colis, le numéro de course, le destinataire et son téléphone ; trois au plus -->
              <div v-if="c.rows" class="mt-2 space-y-2 border-t border-slate-200 pt-2">
                <div v-for="p in c.parcels.slice(0, 3)" :key="p.number" class="flex items-start gap-2 text-sm">
                  <span class="shrink-0 whitespace-nowrap rounded-md bg-slate-100 px-2 py-px font-semibold tabular-nums text-slate-900">{{ p.number }}</span>
                  <p class="min-w-0">
                    <span v-if="p.text" class="block truncate text-slate-600">{{ p.text }}</span>
                    <span v-if="p.phone" class="block font-semibold tabular-nums text-slate-900">{{ p.phone }}</span>
                  </p>
                </div>
                <p v-if="c.parcels.length > 3" class="text-sm font-medium text-slate-600">+ {{ c.parcels.length - 3 }} autre{{ c.parcels.length > 4 ? 's' : '' }}</p>
              </div>
              <p v-if="c.note" class="mt-0.5 text-sm font-semibold text-slate-700">{{ c.note }}</p>
              <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <!-- Livraison : le numéro de course en tête des étiquettes -->
                <span v-if="!c.rows && c.parcels.length" class="whitespace-nowrap rounded-md bg-slate-100 px-2 py-0.5 text-sm font-semibold tabular-nums text-slate-900">{{ c.parcels[0].number }}</span>
                <span v-if="c.toAccept" class="rounded-full bg-amber-50 px-2 py-0.5 text-[13px] font-medium text-amber-800 ring-1 ring-inset ring-amber-200">{{ c.missions.length > 1 ? `${c.toAccept} à accepter` : 'Nouvelle · à accepter' }}</span>
                <span v-else-if="c.started" class="rounded-full bg-blue-50 px-2 py-0.5 text-[13px] font-medium text-blue-800 ring-1 ring-inset ring-blue-200">En route</span>
                <StatusBadge v-else-if="c.status && !c.note && !c.status.endsWith('_assigned')" :status="c.status" :label="c.statusLabel" />
                <span v-if="c.done" :class="['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[13px] font-medium ring-1 ring-inset', c.failed ? 'bg-red-50 text-red-700 ring-red-200' : 'bg-emerald-50 text-emerald-800 ring-emerald-200']">
                  <Icone :nom="c.failed ? 'echec' : 'livre'" taille="petite" />{{ c.done }}
                </span>
                <span v-if="c.stop" class="text-[13px] font-semibold text-[var(--app-color)]">Arrêt n° {{ c.stop }}</span>
                <MissionFlags :missions="c.missions" />
              </div>
            </div>
            <Icone v-if="c.link" nom="ouvrir" class="mt-3 text-slate-500" />
          </div>
          <!-- Rappel : un retour à faire tout près de cette livraison -->
          <p v-if="c.nearby" class="mt-3 flex items-center gap-2 rounded-xl bg-blue-50 px-3 py-2 text-[13px] font-semibold text-blue-800">
            <Icone nom="a-proximite" taille="petite" />{{ c.nearby }}
          </p>
        </component>
      </template>
    </template>

    <!-- Sous les missions : mon véhicule, et signaler un problème (aussi dans Profil) -->
    <div class="grid grid-cols-2 gap-2 pt-2">
      <RouterLink v-if="vehicle?.vehicle && !vehicle.check_needed" to="/livreur/vehicule" class="tap rounded-2xl bg-white p-3 ring-1 ring-slate-200 active:bg-slate-50">
        <span class="flex items-center gap-1.5 font-semibold"><Icone :nom="VEHICLE_TYPES[vehicle.vehicle.type]?.icon || 'vehicule'" />{{ vehicle.vehicle.plate }}</span>
        <span class="block text-sm text-slate-600">Mon véhicule</span>
      </RouterLink>
      <button type="button" :class="['tap rounded-2xl bg-white p-3 text-left ring-1 ring-slate-200 active:bg-slate-50', vehicle?.vehicle && !vehicle.check_needed ? '' : 'col-span-2']" @click="reporting = true">
        <span class="flex items-center gap-1.5 font-semibold text-slate-800"><Icone nom="alerte" />Signaler un problème</span>
        <span class="block text-sm text-slate-600">Panne, accident, contrôle…</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { cachedGet } from '../../composables/useCachedApi'
import { withPending } from '../../composables/useOfflineQueue'
import { useToastStore } from '../../stores/toasts'
import StatusBadge from '../../components/StatusBadge.vue'
import EmptyState from '../../components/mobile/EmptyState.vue'
import InstallBanner from '../../components/mobile/InstallBanner.vue'
import FieldEventSheet from '../../components/courier/FieldEventSheet.vue'
import MissionFlags from '../../components/courier/MissionFlags.vue'
import ShiftCard from '../../components/courier/ShiftCard.vue'
import { fieldEventQueue } from '../../composables/useFieldEvents'
import { VEHICLE_TYPES, km, remainingText } from '../../utils/vehicles'
import { hm, meters } from '../../utils/shifts'
import { buildStops, missionName, missionPlace, nearbyReturn } from '../../utils/route'
import { stopDirections, stopLink, stopNames, stopTasks } from '../../utils/routeStops'
import { currentPosition } from '../../composables/useGeolocation'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notifications'
import { useCourierMessageStore } from '../../stores/courierMessages'
import { enablePush, initPush, push } from '../../composables/usePush'
import { dateTime, localPhone, money } from '../../utils/format'

/**
 * Mes missions (accueil du livreur) : « Avant de partir » (ce qu'il faut faire ou savoir), son itinéraire, puis
 * trois tuiles (à ramasser, à livrer, à retourner) avec leurs sous-onglets : à faire, faits aujourd'hui, échecs.
 */

// Fond et couleur des pastilles d'icône, par ton de la charte
const TONE_ICON = {
  succes: 'bg-emerald-50 text-emerald-700',
  attention: 'bg-amber-50 text-amber-800',
  critique: 'bg-red-50 text-red-700',
  info: 'bg-blue-50 text-blue-800',
  neutre: 'bg-slate-100 text-slate-700',
}

const auth = useAuthStore()
const notifications = useNotificationStore()
const messages = useCourierMessageStore()
const toasts = useToastStore()
const missions = ref([])
const history = ref([])
const wallet = ref(null)
const returnSlips = ref([])
// Bons de remise des décharges : décharges signées à rendre aux clients
const dischargeSlips = ref([])
// Remise confirmée par le client (QR code) : les colis d'un bon se remettent avec les autres, depuis la carte du client
const withQr = computed(() => !!auth.user?.company?.return_confirmation)
const loading = ref(true)
const stale = ref(false)
const error = ref('')
const tab = ref('pickup')
const sub = reactive({ pickup: 'todo', delivery: 'todo', return: 'todo' })
const shift = ref(null)
const mad = ref(null)
const otherDays = ref(0)
const vehicle = ref(null)

// Distribution, mise à disposition seulement : on collecte, on ne ramasse pas
const collects = computed(() => {
  const pickups = missions.value.filter((m) => m.type === 'pickup')
  return pickups.length > 0 && pickups.every((m) => ['distribution', 'mad'].includes(m.order?.activity))
})
const tabs = computed(() => [
  { value: 'pickup', label: collects.value ? 'À collecter' : 'À ramasser', icon: 'ramasser', tone: 'neutre' },
  { value: 'delivery', label: 'À livrer', icon: 'livrer', tone: 'info' },
  { value: 'return', label: 'À retourner', icon: 'retourner', tone: 'attention' },
])
const active = (type) => missions.value.filter((m) => m.type === type)
const finished = (type, status) => history.value.filter((m) => m.type === type && m.status === status)
const count = (type) => active(type).length

const subTabs = computed(() => {
  const done = { pickup: collects.value ? 'Collectés' : 'Ramassés', delivery: 'Livrés', return: 'Retournés' }[tab.value]
  return [
    { value: 'todo', label: 'À faire', count: count(tab.value) },
    { value: 'done', label: done, count: finished(tab.value, 'completed').length },
    ...(tab.value === 'delivery' ? [{ value: 'failed', label: 'Échecs', count: finished('delivery', 'failed').length }] : []),
  ]
})
const summary = computed(() => {
  const which = sub[tab.value]
  if (which === 'failed') return 'Échecs du jour : l\'agence décide de la suite (nouvelle date, retour).'
  if (which === 'done') return 'Missions terminées aujourd\'hui.'
  return {
    pickup: 'Ramassages du jour et en avance. Un colis en retard revient ici quand sa nouvelle date est fixée.',
    delivery: 'Livraisons du jour pas encore faites. Leur ordre de passage se règle dans Mon itinéraire.',
    return: 'Colis à rapporter aux clients. Leur ordre de passage se règle dans Mon itinéraire.',
  }[tab.value]
})
const emptyTitle = computed(() => {
  const which = sub[tab.value]
  if (which === 'failed') return 'Aucun échec aujourd\'hui'
  if (which === 'done') return 'Rien de terminé aujourd\'hui'
  return { pickup: collects.value ? 'Aucune collecte en attente' : 'Aucun ramassage en attente', delivery: 'Aucune livraison en attente', return: 'Aucun retour en attente' }[tab.value]
})

// Itinéraire : arrêts dans l'ordre de passage ; place de chaque mission
const stops = computed(() => buildStops(missions.value))
const stopOf = computed(() => {
  const map = new Map()
  stops.value.forEach((s, i) => s.missions.forEach((m) => map.set(m.id, i + 1)))
  return map
})
const nextStopText = computed(() => {
  const n = stops.value.length
  if (!n) return 'Aucun arrêt pour le moment'
  const next = stops.value[0]
  return `${n} arrêt${n > 1 ? 's' : ''} · prochain : ${next.name}${next.place.zone ? `, ${next.place.zone}` : ''}`
})

// Itinéraire organisé (donné par le serveur) : son prochain arrêt, affiché au-dessus des missions, gardé pour le hors-ligne
const ROUTE_CACHE = 'cache:/courier/route'
const route = ref(null)
async function loadRoute() {
  try {
    const here = await currentPosition(4000)
    const { data } = await http.get('/courier/route', { params: here || {} })
    route.value = data.data
    try { localStorage.setItem(ROUTE_CACHE, JSON.stringify(data.data)) } catch { /* stockage indisponible */ }
  } catch (e) {
    try { route.value = e.response ? null : JSON.parse(localStorage.getItem(ROUTE_CACHE)) } catch { route.value = null }
  }
}
// Arrêts encore à faire d'après la liste des missions (hors ligne, l'itinéraire gardé peut dater)
const stopsLeft = computed(() => {
  const left = new Set(missions.value.filter((m) => !m.offline).map((m) => m.id))
  return route.value?.organized ? route.value.stops.filter((s) => s.assignment_ids.some((id) => left.has(id))) : []
})
const nextStop = computed(() => stopsLeft.value.find((s) => s.number === route.value.next) || stopsLeft.value[0] || null)
const nextMeters = computed(() => (nextStop.value?.number === route.value?.next ? route.value.next_meters ?? null : null))
// Plusieurs colis à ramasser chez la même boutique : l'écran du lot ; retours d'un même client : l'écran de ses colis
const nextLink = computed(() => {
  const mission = missions.value.find((m) => nextStop.value.assignment_ids.includes(m.id))
  const group = mission?.type === 'pickup' && mission.pickup_group
  return group && missions.value.filter((m) => m.pickup_group === group).length > 1 ? `/livreur/ramassage/${group}` : stopLink(nextStop.value)
})

// Avant de partir : pointage, véhicule, signalements, mise à disposition, retours et décharges à remettre, consignes
const reporting = ref(false)
const openEvents = ref([])
const todo = computed(() => {
  const lines = []
  const v = vehicle.value
  if (shift.value?.shift) {
    const s = shift.value.shift
    lines.push({ key: 'shift', tone: s.late_minutes ? 'attention' : 'succes', icon: 'livre', title: `Pointé à ${hm(s.clocked_in_at)}${s.place_label ? ` · ${s.place_label}` : ''}`, text: [s.late_minutes ? `${s.late_minutes} min de retard` : '', s.method === 'manual' ? `Pointé par ${s.recorded_by || 'l\'équipe'}` : ''].filter(Boolean).join(' · ') })
  }
  if (v?.vehicle && v.check_needed) {
    lines.push({ key: 'check', tone: 'attention', icon: 'controle', to: '/livreur/vehicule/etat-des-lieux', title: `Faire l'état des lieux${v.blocks_service ? ' pour commencer' : ''}`, text: `${v.vehicle.name} ${v.vehicle.plate} · dernier relevé ${km(v.vehicle.odometer)}` })
  } else if (v && !v.vehicle && v.free) {
    lines.push({ key: 'take', tone: 'info', icon: 'cle', to: '/livreur/vehicule/etat-des-lieux', title: 'Prendre un véhicule pour la journée', text: `${v.free} véhicule${v.free > 1 ? 's' : ''} libre${v.free > 1 ? 's' : ''} · état des lieux en 1 minute` })
  }
  if (v?.problems?.length) lines.push({ key: 'problems', tone: 'critique', icon: 'refus', title: 'Votre véhicule ne peut pas rouler', text: `${v.problems.join(', ')}. Voyez avec l'agence.` })
  if (v?.maintenance) lines.push({ key: 'maintenance', tone: 'attention', icon: v.maintenance.icon || 'atelier', title: `${v.maintenance.label} ${remainingText(v.maintenance)}`, text: 'Prévenez l\'agence pour prendre rendez-vous au garage.' })
  const pending = fieldEventQueue.pending.length
  if (pending) lines.push({ key: 'events-queue', tone: 'info', icon: 'sablier', title: `${pending} signalement${pending > 1 ? 's' : ''} en attente de réseau`, text: 'Envoi automatique dès que possible.' })
  for (const e of openEvents.value) {
    lines.push({ key: `event${e.id}`, tone: 'attention', icon: e.icon || 'alerte', to: `/livreur/evenements/${e.id}`, title: `${e.type_label} · ${e.status === 'taken' ? 'pris en charge par l\'agence' : 'envoyé à l\'agence'}`, text: `${e.status === 'open' ? 'En attente de réponse' : 'Voir l\'échange'} · « C'est réglé » quand vous reprenez` })
  }
  if (mad.value) lines.push({ key: 'mad', tone: 'neutre', icon: 'marchand', title: `À la disposition de ${mad.value.merchant}`, text: `${mad.value.reserved_now ? 'Ses courses vous sont confiées en priorité' : 'Pas en ce moment'}${mad.value.from ? ` · ${mad.value.from}–${mad.value.to}` : ''}` })
  if (otherDays.value) lines.push({ key: 'other-days', tone: 'neutre', icon: 'date', title: `${otherDays.value} livraison${otherDays.value > 1 ? 's' : ''} prévue${otherDays.value > 1 ? 's' : ''} un autre jour`, text: 'Pas affichée' + (otherDays.value > 1 ? 's' : '') + ' ici : voyez avec l\'agence.' })
  // Bons de retour à faire signer : seulement si l'entreprise ne demande pas la confirmation du client (QR code) ;
  // sinon les colis d'un bon se remettent avec les autres, depuis la carte du client
  for (const s of withQr.value ? [] : returnSlips.value) {
    lines.push({ key: `slip${s.id}`, tone: 'attention', icon: 'bon-retour', to: `/livreur/retours/${s.id}`, title: `${s.orders_count} colis à rendre à ${s.merchant.business_name}`, text: `Bon ${s.reference} · faites signer le client à la remise` })
  }
  for (const s of dischargeSlips.value) {
    lines.push({ key: `discharge${s.id}`, tone: 'info', icon: 'decharge', to: `/livreur/decharges/${s.id}`, title: `${s.orders_count} décharge${s.orders_count > 1 ? 's' : ''} à rendre à ${s.merchant.business_name}`, text: `Bon ${s.reference} · faites signer le client à la remise` })
  }
  if (messages.unread) lines.push({ key: 'messages', tone: 'info', icon: 'message', to: '/livreur/messages', title: `${messages.unread} consigne${messages.unread > 1 ? 's' : ''} de l'agence à lire` })
  return lines
})

async function loadEvents() {
  openEvents.value = ((await http.get('/courier/field-events').catch(() => null))?.data.data || []).filter((e) => e.status !== 'resolved')
}
function fieldEventSent(result) {
  if (result.offline) {
    toasts.success('Pas de réseau : le signalement partira dès que possible.')
    return
  }
  toasts.success('Signalement envoyé : l\'agence est prévenue.')
  if (result.data?.capacity !== 'continue' && auth.user.courier) auth.user.courier.is_available = false
  loadEvents()
  load()
}

const placeOf = (m) => { const p = missionPlace(m); return [p.zone, p.address].filter(Boolean).join(' · ') }
const ICON = { pickup: 'ramasser', delivery: 'livrer', return: 'retourner' }
const TONE = { pickup: 'neutre', delivery: 'info', return: 'attention' }

// Nom coupé à 18 caractères, avec des points de suspension : le numéro ou le nombre de colis qui suit reste lisible
const short = (name, max = 18) => (name && name.length > max ? `${name.slice(0, max).trimEnd()}…` : name || '')
// Numéro de course de chaque colis d'une carte ; à côté, le destinataire et son téléphone
// (ramassage, retour : le titre est déjà le client ; livraison : ils sont en haut de la carte)
const parcelsOf = (ms, type) => ms.filter((m) => m.order?.tracking_code).map((m) => ({
  number: m.order.tracking_code,
  text: type === 'delivery' ? '' : (m.order.recipient?.name || ''),
  phone: type === 'delivery' ? '' : localPhone(m.order.recipient?.phone),
}))
// Livraison : le nom du destinataire, court, puis son téléphone
const recipientPhone = (m, type) => (type === 'delivery' && m.order?.recipient?.name ? localPhone(m.order.recipient.phone) : '')
const titleOf = (m, type) => (type === 'delivery' ? short(missionName(m), 22) : missionName(m))
// Livraison : le titre est le destinataire ; le client (boutique, client MAD ou distribution) vient sous le destinataire
const clientOf = (m, type) => (type === 'delivery' ? m.order?.merchant?.business_name || '' : '')

// Liste de la tuile et du sous-onglet choisis
const cards = computed(() => {
  const type = tab.value
  const which = sub[type]
  if (which !== 'todo') {
    const failed = which === 'failed'
    return finished(type, failed ? 'failed' : 'completed').map((m) => ({
      key: `h${m.id}`,
      icon: failed ? 'echec' : 'livre',
      tone: failed ? 'critique' : 'succes',
      title: titleOf(m, type),
      phone: recipientPhone(m, type),
      parcels: parcelsOf([m], type),
      rows: type !== 'delivery' && !!m.order?.tracking_code,
      client: clientOf(m, type),
      place: placeOf(m),
      cod: type === 'delivery' && !failed ? m.order?.amounts?.cod_amount : 0,
      done: `${failed ? (m.order?.status_label || 'Échec') : { pickup: collects.value ? 'Collecté' : 'Ramassé', delivery: 'Livré', return: 'Retourné' }[type]}${m.completed_at || m.updated_at ? ` · ${dateTime(m.completed_at || m.updated_at)}` : ''}`,
      failed,
      missions: [m],
    }))
  }
  // Tournée organisée : l'ordre choisi par le livreur (donné par le serveur) prime ; sinon livraisons d'un même lot à la suite
  let list = active(type)
  if (type === 'delivery' && !list.some((m) => m.route_position)) {
    const lotOf = (m) => m.order.lot?.id ?? 0
    list = [...list].sort((a, b) => (lotOf(a) === lotOf(b) ? 0 : lotOf(a) === 0 ? 1 : lotOf(b) === 0 ? -1 : lotOf(a) - lotOf(b)))
  }
  // Ramassages : colis d'une même boutique (même adresse) regroupés en une carte ; retours : une carte par client
  const groups = new Map()
  for (const m of list) {
    const merchant = m.order?.merchant?.id ?? m.order?.merchant_id
    const key = m.type === 'pickup' && m.pickup_group ? m.pickup_group : (m.type === 'return' && merchant ? `retour-${merchant}` : `m${m.id}`)
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key).push(m)
  }
  const lotCount = (id) => list.filter((m) => m.order.lot?.id === id).length
  let previousLot = null
  return [...groups].map(([key, ms]) => {
    const first = ms[0]
    const lot = type === 'delivery' ? first.order.lot : null
    const lotHeader = lot && lot.id !== previousLot && lotCount(lot.id) > 1 ? { name: lot.name, count: lotCount(lot.id) } : null
    previousLot = lot?.id ?? null
    const near = type === 'delivery' ? nearbyReturn(first, stops.value) : null
    const returnGroup = type === 'return' && key.startsWith('retour-') ? key.slice(7) : null
    return {
      key,
      lotHeader,
      link: returnGroup ? `/livreur/retour/${returnGroup}` : (ms.length > 1 ? `/livreur/ramassage/${key}` : `/livreur/missions/${first.id}`),
      icon: ms.length > 1 && !returnGroup ? 'marchand' : ICON[type],
      tone: TONE[type],
      title: ms.length > 1 && !returnGroup ? `${short(missionName(first))} : ${ms.length} colis` : titleOf(first, type),
      phone: recipientPhone(first, type),
      note: returnGroup ? `${ms.length} colis à rendre · rien à encaisser` : '',
      parcels: parcelsOf(ms, type),
      rows: type !== 'delivery' && ms.some((m) => m.order?.tracking_code),
      client: clientOf(first, type),
      place: placeOf(first),
      cod: type === 'delivery' && !first.order.billed_monthly ? first.order.amounts?.cod_amount : 0,
      toAccept: ms.filter((m) => m.status === 'assigned').length,
      started: returnGroup ? ms.some((m) => m.order.status === 'returning') : ms.length > 1 && ms.some((m) => m.order.status === 'pickup_in_progress'),
      status: first.order.status,
      statusLabel: first.order.status_label,
      stop: stopOf.value.get(first.id),
      nearby: near ? `Retour à faire à ${near.km < 1 ? `${Math.max(100, Math.round(near.km * 10) * 100)} m` : `${near.km.toFixed(1)} km`} : ${near.stop.name} (${near.stop.missions.filter((m) => m.type === 'return').length} colis)` : '',
      missions: ms,
    }
  })
})

let firstLoad = true
async function load() {
  try {
    const [m, w, r, h, d] = await Promise.all([
      cachedGet('/courier/missions'),
      cachedGet('/courier/wallet'),
      cachedGet('/courier/return-slips').catch(() => null),
      cachedGet('/courier/missions?history=1').catch(() => null),
      cachedGet('/courier/discharge-slips').catch(() => null),
    ])
    returnSlips.value = r?.data.data || []
    dischargeSlips.value = d?.data.data || []
    missions.value = withPending(m.data.data)
    history.value = h?.data.data || []
    messages.setUnread(m.data.meta?.unread_messages)
    mad.value = m.data.meta?.mad || null
    otherDays.value = m.data.meta?.other_days || 0
    vehicle.value = m.data.meta?.vehicle || null
    wallet.value = w.data.data
    stale.value = m.stale || w.stale
    error.value = ''
    // Première ouverture : la première tuile qui a des missions
    if (firstLoad && !count(tab.value)) tab.value = ['pickup', 'delivery', 'return'].find((t) => count(t)) || tab.value
    firstLoad = false
  } catch (e) {
    error.value = apiErrorMessage(e, 'Impossible de charger vos missions.')
  } finally {
    loading.value = false
  }
  loadRoute()
}

// Pointage fait : le livreur est en service (sauf état des lieux du véhicule à faire)
function clocked(isAvailable) {
  if (auth.user.courier) auth.user.courier.is_available = isAvailable
  load()
}

// Invitation masquée 3 jours après « Plus tard »
const pushInviteHiddenUntil = ref(Number((() => { try { return localStorage.getItem('push-invite-hidden') } catch { return 0 } })() || 0))
const showPushInvite = computed(() => push.checked && push.supported && push.serverEnabled && !push.subscribed
  && push.permission !== 'denied' && Date.now() > pushInviteHiddenUntil.value)
function dismissPushInvite() {
  pushInviteHiddenUntil.value = Date.now() + 3 * 86400000
  try { localStorage.setItem('push-invite-hidden', String(pushInviteHiddenUntil.value)) } catch { /* stockage indisponible */ }
}

// Nouvelle mission ou notification reçue en temps réel : liste rechargée
watch(() => notifications.unread, () => {
  load()
  loadEvents()
})

// Actions faites hors connexion envoyées : liste rechargée
window.addEventListener('offline-synced', load)
onBeforeUnmount(() => window.removeEventListener('offline-synced', load))

onMounted(() => {
  load()
  loadEvents()
  initPush()
})
</script>
