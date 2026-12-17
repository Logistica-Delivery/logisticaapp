<template>
  <section v-if="state" class="card space-y-3 p-4 text-sm">
    <!-- Numéro des alertes des administrateurs -->
    <template v-if="!isMessages">
      <div class="space-y-1">
        <h2 class="flex items-center gap-1.5 text-base font-semibold"><Icone nom="notifications" />WhatsApp des alertes administrateurs</h2>
        <p class="text-slate-600">
          Un second numéro WhatsApp, relié en scannant un QR code, réservé à l'administration : il envoie seulement les alertes
          destinées aux administrateurs (zones dont la réussite baisse, clients en baisse, livreurs dont les échecs doublent…).
          Il n'écrit jamais aux clients ni aux destinataires : eux reçoivent les messages de la connexion officielle ou du numéro relié par QR code ci-dessus.
        </p>
      </div>

      <div class="rounded-lg bg-amber-50 p-3 text-amber-900">
        <p class="font-semibold">Quel numéro utiliser ?</p>
        <ul class="list-disc space-y-0.5 pl-5">
          <li>Un numéro à part, dédié aux alertes : jamais celui de l'entreprise ni celui des clients.</li>
          <li>Un numéro déjà utilisé normalement quelques jours sur un téléphone (pas une puce toute neuve).</li>
          <li>Enregistré dans les contacts des administrateurs, qui lui répondent au moins une fois.</li>
          <li>Gardez ce téléphone allumé avec WhatsApp et Internet : resté éteint environ 14 jours, WhatsApp délie la connexion.</li>
        </ul>
        <p class="mt-1 text-xs">
          Connexion non officielle : WhatsApp peut la couper. Si c'est le cas, les administrateurs sont prévenus dans la cloche et par e-mail,
          et les alertes restent visibles dans l'application.
        </p>
      </div>
    </template>

    <!-- Numéro des messages ordinaires (clients, destinataires) -->
    <template v-else>
      <div class="space-y-1">
        <h2 class="flex items-center gap-1.5 text-base font-semibold"><Icone nom="qr-code" />Connexion par QR code</h2>
        <p class="text-slate-600">
          Sans connexion officielle, les messages automatiques (courses reçues, livraisons, échecs, paiements…) peuvent partir
          d'un numéro WhatsApp relié en scannant un QR code, sans attendre l'approbation des modèles par Meta.
          Dès que la connexion officielle ci-dessus est branchée, c'est elle qui envoie les messages.
        </p>
      </div>

      <div class="rounded-lg bg-amber-50 p-3 text-amber-900">
        <p class="font-semibold">Important : un numéro spécial, réservé uniquement à ces envois</p>
        <ul class="list-disc space-y-0.5 pl-5">
          <li>Prenez un numéro dédié seulement aux messages automatiques de l'application : jamais un numéro personnel, ni celui de l'entreprise, ni celui des alertes des administrateurs.</li>
          <li>N'utilisez pas ce numéro pour discuter : les réponses qu'il reçoit ne sont pas lues par l'application (commandes et reports par WhatsApp : connexion officielle seulement).</li>
          <li>Un numéro déjà utilisé normalement quelques jours sur un téléphone (pas une puce toute neuve).</li>
          <li>Gardez ce téléphone allumé avec WhatsApp et Internet : resté éteint environ 14 jours, WhatsApp délie la connexion.</li>
        </ul>
        <p class="mt-1 text-xs">
          Connexion non officielle : WhatsApp peut la couper ou bloquer le numéro s'il envoie trop de messages. Les envois sont espacés
          et plafonnés à l'heure ; au-delà, ou si la connexion est coupée, le SMS de repli prend le relais s'il est activé, et les
          administrateurs sont prévenus dans la cloche et par e-mail.
        </p>
      </div>
    </template>

    <p v-if="!state.available" class="text-slate-600">
      Pas encore installé sur le serveur{{ isMessages ? '.' : ' : les alertes partent par le numéro de l\'entreprise.' }}
    </p>

    <!-- Relié -->
    <template v-else-if="state.status === 'connected'">
      <p class="flex flex-wrap items-center gap-1.5">
        <span class="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true" />
        <span>Relié<template v-if="state.phone"> : <b>{{ state.phone }}</b></template><template v-if="state.name"> ({{ state.name }})</template>. {{ connectedText }}</span>
      </p>
      <div class="flex flex-wrap gap-2">
        <button type="button" class="btn-secondary" :disabled="busy" @click="test">M'envoyer un essai</button>
        <button type="button" class="btn-secondary text-red-700" :disabled="busy" @click="disconnect">Délier ce numéro</button>
      </div>
    </template>

    <!-- QR code à scanner -->
    <template v-else-if="state.status === 'scanning'">
      <p class="font-medium">Scannez ce QR code avec le téléphone {{ isMessages ? 'du numéro réservé aux messages' : 'du numéro des alertes' }}</p>
      <p class="text-slate-600">Sur ce téléphone : WhatsApp › Réglages › Appareils connectés › Connecter un appareil.</p>
      <img v-if="state.qr" :src="`data:image/png;base64,${state.qr}`" alt="QR code WhatsApp" class="h-56 w-56 rounded bg-white p-2">
      <p v-else class="text-slate-600">Préparation du QR code…</p>
      <button type="button" class="text-blue-600" :disabled="busy" @click="disconnect">Annuler</button>
    </template>

    <!-- Pas relié -->
    <template v-else>
      <p>{{ isMessages ? 'Pas de numéro relié par QR code.' : 'Pas de numéro relié : les alertes des administrateurs partent par le numéro de l\'entreprise.' }}</p>
      <button type="button" class="btn-primary" :disabled="busy" @click="connect">Relier par QR code</button>
    </template>

    <p v-if="state.error" class="text-red-700">{{ state.error }}</p>
  </section>
</template>

<script setup>
import Icone from './ui/Icone.vue'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../bootstrap/axios'
import { useToastStore } from '../stores/toasts'
import { confirmDialog } from '../composables/useDialog'

/**
 * WhatsApp › Connexion : numéro relié en scannant un QR code. « alerts » : alertes des administrateurs ;
 * « messages » : messages ordinaires aux clients et destinataires quand la connexion officielle n'est pas branchée.
 * Le QR code se renouvelle tout seul jusqu'au scan.
 */
const props = defineProps({
  line: { type: String, default: 'alerts' },
})
const emit = defineEmits(['changed'])

const toasts = useToastStore()
const state = ref(null)
const busy = ref(false)
let timer = null

const isMessages = computed(() => props.line === 'messages')
const endpoint = computed(() => (isMessages.value ? '/qr-whatsapp' : '/alert-whatsapp'))
const connectedText = computed(() => {
  if (!isMessages.value) return 'Les alertes des administrateurs partent par ce numéro.'
  return state.value?.in_use
    ? 'Les messages aux clients et aux destinataires partent par ce numéro.'
    : 'La connexion officielle est branchée (ou les envois sont simulés) : ce numéro n\'envoie rien pour l\'instant.'
})

async function load() {
  try {
    const { data } = await http.get(endpoint.value)
    const before = state.value?.status
    state.value = data.data
    if (before !== undefined && before !== data.data.status) emit('changed')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function run(request, success) {
  busy.value = true
  try {
    const { data } = await request()
    if (data.data?.status !== undefined && data.data?.available !== undefined) {
      const before = state.value?.status
      state.value = data.data
      if (before !== data.data.status) emit('changed')
    }
    if (success) toasts.success(success)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

const connect = () => run(() => http.post(`${endpoint.value}/connect`))
const test = () => run(() => http.post(`${endpoint.value}/test`), 'Essai envoyé sur votre WhatsApp.')

async function disconnect() {
  const question = isMessages.value
    ? 'Délier ce numéro ? Sans connexion officielle, les messages aux clients ne partiront plus par WhatsApp.'
    : 'Délier ce numéro ? Les alertes des administrateurs repartiront par le numéro de l\'entreprise.'
  if (state.value.status === 'connected' && !(await confirmDialog(question))) return
  await run(() => http.delete(endpoint.value))
}

// Pendant le scan : état et QR code relus toutes les 3 secondes
watch(() => state.value?.status, (status) => {
  clearInterval(timer)
  timer = status === 'scanning' ? setInterval(load, 3000) : null
})

onMounted(load)
onBeforeUnmount(() => clearInterval(timer))
</script>
