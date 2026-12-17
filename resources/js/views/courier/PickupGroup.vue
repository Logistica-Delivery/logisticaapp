<template>
  <div v-if="missions.length" class="space-y-4 pb-36">
    <!-- La boutique -->
    <section class="m-card p-4 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold uppercase tracking-wide text-[var(--app-color)]">Ramassage groupé</span>
        <span class="rounded-full bg-indigo-100 text-indigo-800 text-xs font-semibold px-2 py-0.5">{{ missions.length }} colis</span>
      </div>
      <p v-if="offlineCount" class="rounded-xl bg-sky-50 text-sky-900 p-3 text-sm">
        <Icone nom="sablier" taille="petite" class="inline" /> Enregistré sur votre téléphone : envoi automatique au retour du réseau.
      </p>
      <p v-if="gain" class="text-sm font-semibold text-emerald-700"><Icone nom="gain" taille="petite" class="inline" /> Votre gain prévu : + {{ money(gain) }}</p>
      <p class="text-xl font-bold">{{ shop.name }}</p>
      <p class="text-slate-700"><Icone nom="adresse" taille="petite" class="inline" /> {{ shop.zone }}<span v-if="shop.address"> · {{ shop.address }}</span></p>
      <p v-if="shop.landmark" class="text-slate-600">Repère : {{ shop.landmark }}</p>

      <div class="grid grid-cols-3 gap-2 pt-2">
        <a :href="telLink(shop.phone)" class="tap rounded-2xl bg-slate-100 py-3 flex flex-col items-center gap-1 text-sm font-medium active:bg-slate-200">
          <Icone nom="appeler" taille="grande" />Appeler
        </a>
        <a :href="whatsappLink(shop.phone)" target="_blank" class="tap rounded-2xl bg-slate-100 py-3 flex flex-col items-center gap-1 text-sm font-medium active:bg-slate-200">
          <Icone nom="message" taille="grande" />WhatsApp
        </a>
        <a :href="mapsLink(shop.lat, shop.lng, `${shop.address || ''} ${shop.zone}`)" target="_blank" class="tap rounded-2xl bg-slate-100 py-3 flex flex-col items-center gap-1 text-sm font-medium active:bg-slate-200">
          <Icone nom="itineraire" taille="grande" />Itinéraire
        </a>
      </div>
    </section>

    <!-- Les colis : décocher ceux qui ne sont pas prêts -->
    <section class="m-card divide-y">
      <p class="p-4 text-sm text-slate-600">
        {{ toAccept.length ? 'Acceptez les colis, puis cochez ceux que vous récupérez.' : scanning ? 'Les colis se cochent au fur et à mesure que vous scannez leur étiquette.' : 'Décochez un colis que la boutique ne vous remet pas, ou scannez les étiquettes.' }}
      </p>
      <!-- Scan des étiquettes (facultatif) : chaque colis scanné se coche -->
      <div v-if="canScan" class="px-4 pb-4">
        <button type="button" class="m-btn-secondary" @click="openScanner"><Icone nom="scanner" />Scanner les colis<template v-if="scanned.size"> ({{ scanned.size }}/{{ active.length }} scannés)</template></button>
      </div>
      <label v-for="m in missions" :key="m.id" class="flex items-start gap-3 p-4">
        <input
          v-model="checked"
          type="checkbox"
          :value="m.id"
          class="mt-1 h-6 w-6 rounded accent-[var(--app-color)]"
          :disabled="m.status === 'assigned'"
          :aria-label="`Colis ${m.order.tracking_code}`"
        >
        <span class="flex-1 min-w-0">
          <span class="block font-semibold truncate">{{ m.order.recipient.name || m.order.recipient.phone }}</span>
          <span v-if="m.order.department" class="block text-sm text-violet-800 truncate"><Icone nom="entreprise" taille="petite" class="inline" /> {{ m.order.department.label }}<template v-if="m.order.to_department"> → {{ m.order.to_department.label }}</template></span>
          <span class="block text-sm text-slate-600 truncate"><Icone nom="livrer" taille="petite" class="inline" /> vers {{ m.order.delivery.zone_name }} · {{ m.order.package.description || 'Colis' }}<template v-if="severalShipments(m.order.package) || m.order.package.pli_kind"> · {{ shipmentLabel(m.order.package) }}</template></span>
          <span class="flex flex-wrap items-center gap-2 mt-1">
            <span v-if="m.status === 'assigned'" class="rounded-full bg-amber-100 text-amber-800 text-xs font-semibold px-2 py-0.5">À accepter</span>
            <StatusBadge v-else :status="m.order.status" :label="m.order.status_label" />
            <span v-if="m.offline" class="inline-flex items-center gap-1 rounded-full bg-sky-100 text-sky-800 text-xs font-semibold px-2 py-0.5"><Icone nom="sablier" taille="petite" />À envoyer</span>
            <span v-if="m.order.package.requires_discharge" class="inline-flex items-center gap-1 rounded-full bg-indigo-100 text-indigo-800 text-xs font-semibold px-2 py-0.5" title="Prenez la décharge auprès du client"><Icone nom="decharge" taille="petite" />Décharge à prendre</span>
            <span v-if="m.order.package.is_fragile" class="inline-flex items-center gap-1 rounded-full bg-red-100 text-red-700 text-xs font-semibold px-2 py-0.5"><Icone nom="fragile" taille="petite" />Fragile</span>
            <span v-if="m.order.package.is_express" class="inline-flex items-center gap-1 rounded-full bg-red-100 text-red-700 text-xs font-semibold px-2 py-0.5"><Icone nom="rapide" taille="petite" />Express</span>
            <span class="font-mono text-xs text-slate-400">{{ m.order.tracking_code }}</span>
            <span v-if="scanned.has(m.id)" class="inline-flex items-center gap-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold px-2 py-0.5"><Icone :nom="scanned.get(m.id) === 'scan' ? 'scanner' : 'clavier'" taille="petite" />{{ scanned.get(m.id) === 'scan' ? 'Scanné' : 'Code tapé' }}</span>
          </span>
        </span>
        <RouterLink :to="`/livreur/missions/${m.id}`" class="text-[var(--app-color)] text-sm font-medium whitespace-nowrap" @click.stop>Détail ›</RouterLink>
      </label>
    </section>

    <!-- Actions -->
    <div class="fixed bottom-16 inset-x-0 z-20 bg-white border-t pb-safe">
      <div class="mx-auto max-w-lg p-3 space-y-2">
        <button v-if="toAccept.length" class="m-btn-success text-lg py-5" :disabled="busy" @click="acceptAll">
          <Icone nom="valider" />Accepter {{ toAccept.length > 1 ? `les ${toAccept.length} colis` : 'le colis' }}
        </button>
        <template v-if="active.length">
          <button v-if="toStart.length" class="m-btn-primary text-lg py-5" :disabled="busy" @click="leave"><Icone nom="livrer" />Je pars chez {{ shop.name }}</button>
          <button v-else class="m-btn bg-action text-white text-lg py-5" :disabled="busy || !pickedCount" @click="openPicked">
            <Icone nom="valider" />J'ai tout récupéré ({{ pickedCount }}/{{ active.length }})
          </button>
        </template>
        <p v-if="toAccept.length" class="text-center text-xs text-slate-600">Pour refuser un colis, ouvrez son détail.</p>
      </div>
    </div>

    <!-- Scanner : caméra, et code tapé si l'étiquette est abîmée -->
    <QrScanner :open="scannerOpen" :title="`${scanned.size} / ${active.length} colis scannés`" :message="scanMessage" @code="onCode($event, 'scan')" @close="scannerOpen = false">
      <form class="flex gap-2" @submit.prevent="typeCode">
        <input v-model="typedCode" type="text" autocapitalize="characters" class="m-input flex-1 text-slate-900 uppercase" placeholder="Étiquette abîmée : code du colis" aria-label="Code du colis">
        <button class="rounded-xl bg-white/15 px-4 font-semibold" :disabled="!typedCode.trim()">OK</button>
      </form>
    </QrScanner>

    <!-- Départements du client : qui remet les colis -->
    <BottomSheet :open="sheet === 'handover'" :title="`${pickedCount} colis récupéré${pickedCount > 1 ? 's' : ''}`" @close="sheet = null">
      <div class="space-y-4">
        <HandoverFields :model="handover" :proof="handoverOrder?.department_proof || {}" :department="handoverDepartments.length === 1 ? handoverDepartments[0] : null" />
        <p v-if="handoverDepartments.length > 1" class="text-sm text-slate-600">Départements : {{ handoverDepartments.map((d) => d.label).join(', ') }}</p>
        <template v-if="missing.length">
          <p class="text-sm text-slate-600">{{ missing.length }} colis non remis retournent à l'agence :</p>
          <ChoiceChips v-model="incident.reason" :options="reasonOptions" label="Motif" />
        </template>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-success" :disabled="busy || (missing.length && !incident.reason)" @click="confirmHandover"><Icone nom="valider" />Valider le ramassage</button>
      </div>
    </BottomSheet>

    <!-- Colis non remis : motif -->
    <BottomSheet :open="sheet === 'missing'" :title="`${missing.length} colis non remis`" @close="sheet = null">
      <div class="space-y-4">
        <p class="text-sm text-slate-600">Ces colis retournent à l'agence pour un prochain ramassage :</p>
        <ul class="text-sm font-medium space-y-0.5">
          <li v-for="m in missing" :key="m.id"><Icone nom="course" taille="petite" class="inline" /> {{ m.order.recipient.name || m.order.recipient.phone }} <span class="font-mono text-xs text-slate-400">{{ m.order.tracking_code }}</span></li>
        </ul>
        <ChoiceChips v-model="incident.reason" :options="reasonOptions" label="Motif" />
        <textarea v-model="incident.note" rows="2" class="m-input" :placeholder="noteRequired ? 'Précisez (obligatoire)' : 'Précisez (facultatif) : ex. colis pas encore emballé'" />
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-success" :disabled="busy || !incident.reason || (noteRequired && !incident.note.trim())" @click="confirmPicked()">
          <Icone nom="valider" />Valider : {{ pickedCount }} récupéré{{ pickedCount > 1 ? 's' : '' }}
        </button>
      </div>
    </BottomSheet>
  </div>
  <p v-else class="text-center text-slate-400 py-10">Chargement…</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import HandoverFields from '../../components/courier/HandoverFields.vue'
import { asksHandover, blankHandover, handoverPayload } from '../../utils/handover'
import StatusBadge from '../../components/StatusBadge.vue'
import BottomSheet from '../../components/mobile/BottomSheet.vue'
import ChoiceChips from '../../components/mobile/ChoiceChips.vue'
import QrScanner from '../../components/mobile/QrScanner.vue'
import { useAuthStore } from '../../stores/auth'
import { cachedGet } from '../../composables/useCachedApi'
import { useToastStore } from '../../stores/toasts'
import { currentPosition } from '../../composables/useGeolocation'
import { sendStatus, withPending } from '../../composables/useOfflineQueue'
import { reasonsFor } from '../../utils/reasons'
import { mapsLink, money, severalShipments, shipmentLabel, telLink, whatsappLink } from '../../utils/format'

/**
 * Une mission par boutique : tous les colis à ramasser chez le même client, à la même adresse.
 * Le livreur accepte le lot, part, puis valide d'un geste ; un colis décoché retourne à l'agence
 * avec un motif. Les livraisons restent une mission par colis.
 */
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toasts = useToastStore()

const missions = ref([])
// Toutes les missions du livreur (message utile quand le colis scanné n'est pas de ce lot)
const allMissions = ref([])
const checked = ref([])
const reasons = ref([])
const busy = ref(false)
const sheet = ref(null)
const sheetError = ref('')
const incident = reactive({ reason: null, note: '' })

// Hors connexion : réglage du livreur (sa fiche), sinon celui de l'entreprise
const offlineEnabled = computed(() => auth.user?.courier?.can?.offline ?? !!auth.user?.company?.offline_courier_actions)
const OFFLINE_SAVED = 'Enregistré sur le téléphone : envoi automatique au retour du réseau.'

const shop = computed(() => {
  const o = missions.value[0].order
  return { name: o.merchant?.business_name || o.pickup.contact_name || 'la boutique', phone: o.pickup.phone, zone: o.pickup.zone_name, address: o.pickup.address, landmark: o.pickup.landmark, lat: o.pickup.lat, lng: o.pickup.lng }
})
const toAccept = computed(() => missions.value.filter((m) => m.status === 'assigned'))
const active = computed(() => missions.value.filter((m) => ['accepted', 'in_progress'].includes(m.status) && ['pickup_assigned', 'pickup_in_progress'].includes(m.order.status)))
const toStart = computed(() => active.value.filter((m) => m.order.status === 'pickup_assigned'))
const picked = computed(() => active.value.filter((m) => checked.value.includes(m.id)))
const missing = computed(() => active.value.filter((m) => !checked.value.includes(m.id)))
const pickedCount = computed(() => picked.value.length)
const offlineCount = computed(() => missions.value.filter((m) => m.offline).length)
const gain = computed(() => missions.value.reduce((sum, m) => sum + (m.gain || 0), 0))
const reasonOptions = computed(() => reasonsFor(reasons.value, 'pickup', missions.value[0]?.order.activity)
  .map((r) => ({ value: r.id, label: r.label })))
const noteRequired = computed(() => !!reasons.value.find((r) => r.id === incident.reason)?.requires_note)

async function load() {
  let data
  try {
    ;({ data } = await cachedGet('/courier/missions'))
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    return
  }
  allMissions.value = withPending(data.data)
  const list = allMissions.value.filter((m) => m.type === 'pickup' && m.pickup_group === route.params.key
    // Déjà récupéré (hors connexion compris) : sort du lot
    && ['pickup_assigned', 'pickup_in_progress'].includes(m.order.status))
  const known = new Set(missions.value.map((m) => m.id))
  missions.value = list
  // Colis cochés par défaut, y compris ceux ajoutés depuis l'ouverture
  checked.value = list.filter((m) => !known.has(m.id) || checked.value.includes(m.id)).map((m) => m.id)
  if (list.length === 1) router.replace(`/livreur/missions/${list[0].id}`)
  else if (!list.length) router.replace('/livreur')
}

async function acceptAll() {
  busy.value = true
  try {
    for (const m of toAccept.value) await http.post(`/courier/assignments/${m.id}/accept`)
    toasts.success('Ramassage accepté.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    await load()
    busy.value = false
  }
}

/**
 * Même statut pour plusieurs colis. Continue après un refus du serveur (colis annulé entre-temps)
 * et renvoie le bilan.
 */
async function sendAll(list, extra) {
  const position = await currentPosition()
  const report = { done: 0, offline: 0, errors: [] }
  for (const m of list) {
    try {
      const result = await sendStatus(m.order, { ...(typeof extra === 'function' ? extra(m) : extra), ...(position || {}) }, offlineEnabled.value)
      result.offline ? report.offline++ : report.done++
    } catch (e) {
      report.errors.push(`${m.order.tracking_code} : ${apiErrorMessage(e)}`)
    }
  }
  return report
}

function announce(report, success) {
  if (report.errors.length) toasts.error(report.errors.join(' · '))
  if (report.offline) toasts.success(OFFLINE_SAVED)
  else if (report.done) toasts.success(success)
}

async function leave() {
  busy.value = true
  try {
    announce(await sendAll(toStart.value, { status: 'pickup_in_progress' }), 'Bonne route !')
    await load()
  } finally {
    busy.value = false
  }
}

// Départements du client parmi les colis récupérés : qui les remet
const handoverOrder = computed(() => picked.value.map((m) => m.order).find(asksHandover) || null)
const handoverDepartments = computed(() => [...new Map(picked.value.filter((m) => m.order.department).map((m) => [m.order.department.id, m.order.department])).values()])
const handover = reactive({ handed_by_name: '', handed_by_role: '', signature: null })
// Une fois signé, le message « Faites signer… » de l'essai précédent disparaît
watch(() => handover.signature, (v) => { if (v && /signe/i.test(sheetError.value)) sheetError.value = '' })

function openPicked() {
  if (handoverOrder.value) {
    Object.assign(handover, blankHandover(handoverOrder.value))
    Object.assign(incident, { reason: null, note: '' })
    sheetError.value = ''
    sheet.value = 'handover'
    return
  }
  if (!missing.value.length) return confirmPicked()
  Object.assign(incident, { reason: null, note: '' })
  sheetError.value = ''
  sheet.value = 'missing'
}

function confirmHandover() {
  try {
    confirmPicked(handoverPayload(handoverOrder.value, handover))
  } catch (e) {
    sheetError.value = e.message
  }
}

async function confirmPicked(extra = {}) {
  busy.value = true
  try {
    const left = missing.value
    const done = picked.value
    // Colis scanné ou code tapé : noté dans le journal du colis
    const report = await sendAll(done, (m) => ({ status: 'picked_up', ...extra, ...(scanned.has(m.id) ? { pickup_check: scanned.get(m.id) } : {}) }))
    if (left.length) {
      // Colis non remis : retour à « Validée », l'agence le reprogramme
      const back = await sendAll(left, { status: 'confirmed', incident_reason_id: incident.reason, note: incident.note || undefined })
      report.offline += back.offline
      report.errors.push(...back.errors)
    }
    sheet.value = null
    announce(report, `${done.length} colis récupéré${done.length > 1 ? 's' : ''}. Bravo !`)
    await load()
  } finally {
    busy.value = false
  }
}

// Scan des étiquettes (facultatif) : au premier scan, seuls les colis scannés restent cochés
const canScan = computed(() => active.value.length > 0 && !toStart.value.length)
const scannerOpen = ref(false)
const scanning = ref(false)
const scanned = reactive(new Map())
const scanMessage = ref(null)
const typedCode = ref('')
function openScanner() {
  if (!scanning.value) {
    checked.value = checked.value.filter((id) => scanned.has(id))
    scanning.value = true
  }
  scanMessage.value = null
  scannerOpen.value = true
}
function onCode(code, method) {
  const say = (ok, text) => { scanMessage.value = { ok, text, at: Date.now() } }
  const mine = active.value.find((m) => [m.order.tracking_code, m.order.tracking_key].some((c) => c?.toUpperCase() === code))
  if (mine) {
    if (scanned.has(mine.id)) return say(true, `Déjà scanné : ${mine.order.recipient.name || code}`)
    scanned.set(mine.id, method)
    if (!checked.value.includes(mine.id)) checked.value = [...checked.value, mine.id]
    const left = active.value.length - scanned.size
    return say(true, `${mine.order.recipient.name || code}${left ? ` · encore ${left}` : ' · tous les colis sont scannés'}`)
  }
  if (missions.value.some((m) => m.order.tracking_code?.toUpperCase() === code)) return say(false, 'Acceptez d\'abord ce colis.')
  const other = allMissions.value.find((m) => m.order.tracking_code?.toUpperCase() === code)
  if (other?.type === 'pickup') return say(false, `Ce colis est à récupérer chez ${other.order.merchant?.business_name || 'un autre client'}.`)
  if (other) return say(false, 'Ce colis est déjà récupéré.')
  return say(false, `Le colis ${code} n'est pas à récupérer ici.`)
}
function typeCode() {
  onCode(typedCode.value.trim().toUpperCase(), 'code')
  typedCode.value = ''
}

// Actions hors connexion envoyées : état du serveur rechargé
window.addEventListener('offline-synced', load)
onBeforeUnmount(() => window.removeEventListener('offline-synced', load))

onMounted(async () => {
  await load()
  reasons.value = (await cachedGet('/incident-reasons').catch(() => ({ data: { data: [] } }))).data.data
})
</script>
