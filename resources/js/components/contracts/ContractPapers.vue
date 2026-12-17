<template>
  <!-- Papiers d'un contrat (contrat signé, avenant…) : l'équipe ajoute et supprime, le client consulte -->
  <div v-if="!client || papers.length" class="space-y-2 text-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="font-semibold"><Icone nom="document" taille="petite" class="inline align-[-0.15em]" /> {{ client ? 'Mon contrat signé' : 'Contrat papier' }}</p>
      <button v-if="canManage && !adding" type="button" class="text-blue-600" @click="startAdding">+ Ajouter un papier</button>
    </div>

    <p v-if="loading" class="text-slate-600">Chargement…</p>
    <p v-else-if="loadError" class="field-error">{{ loadError }}</p>
    <ul v-else-if="papers.length" class="divide-y divide-slate-100 rounded border border-slate-200 bg-white">
      <li v-for="d in papers" :key="d.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
        <span class="min-w-0 flex-1">
          <span class="font-medium">{{ d.name }}</span>
          <span v-if="d.label && d.kind !== 'other'" class="text-slate-600"> · {{ d.kind_label }}</span>
          <span class="block text-xs text-slate-600">
            {{ d.signed_on ? `signé le ${date(d.signed_on)}` : `ajouté le ${date(d.added_on)}` }}<template v-if="d.added_by"> · par {{ d.added_by }}</template>
            <template v-if="!client && showsClient"> · {{ d.client_visible ? 'visible par le client' : 'interne' }}</template>
          </span>
        </span>
        <button type="button" class="text-blue-600" :disabled="opening === d.id" @click="openFile(d)">{{ opening === d.id ? 'Ouverture…' : 'Voir' }}</button>
        <button v-if="d.has_original" type="button" class="text-slate-600" @click="openFile(d, true)">Original</button>
        <button v-if="canManage" type="button" class="text-red-600" :aria-label="`Supprimer le papier ${d.name}`" @click="remove(d)"><Icone nom="fermer" taille="petite" class="inline" /></button>
      </li>
    </ul>
    <p v-else-if="!adding" class="text-slate-600">Aucun papier joint à ce contrat.</p>

    <div v-if="adding" class="space-y-2 rounded border border-slate-200 bg-slate-50 p-3">
      <div class="grid gap-2 sm:grid-cols-2">
        <div>
          <label class="label" :for="`${uid}-kind`">Papier</label>
          <select :id="`${uid}-kind`" v-model="form.kind" class="input">
            <option v-for="k in kinds" :key="k.value" :value="k.value">{{ k.label }}</option>
          </select>
        </div>
        <div>
          <label class="label" :for="`${uid}-label`">Nom ou référence{{ form.kind === 'other' ? ' *' : '' }}</label>
          <input :id="`${uid}-label`" v-model="form.label" class="input" maxlength="80" placeholder="Contrat n° 2026-014…">
        </div>
        <div>
          <label class="label" :for="`${uid}-date`">Date de signature</label>
          <input :id="`${uid}-date`" v-model="form.signed_on" type="date" class="input">
        </div>
        <div>
          <label class="label" :for="`${uid}-file`">Photo ou PDF *</label>
          <input :id="`${uid}-file`" ref="input" type="file" accept="image/*,application/pdf" class="text-sm" @change="pick">
          <p v-if="photo?.meta?.scanned" class="mt-1 text-xs text-green-700"><Icone nom="document" taille="petite" class="inline align-text-bottom" /> Document scanné{{ photo.original ? ', original gardé' : '' }}</p>
        </div>
      </div>
      <label v-if="showsClient" class="flex items-center gap-2">
        <input v-model="form.client_visible" type="checkbox"> Visible par le client dans son espace
      </label>
      <p class="text-xs text-slate-600">Plusieurs pages : joignez un PDF, ou ajoutez une photo par page. 15 Mo au plus.</p>
      <p v-if="error" class="field-error">{{ error }}</p>
      <div class="flex gap-2">
        <button type="button" class="btn-secondary" @click="adding = false">Annuler</button>
        <button type="button" class="btn-primary flex-1" :disabled="busy || !file" @click="save">{{ busy ? 'Envoi…' : 'Joindre au contrat' }}</button>
      </div>
    </div>

    <!-- Photo : passée au scanner (recadrée, redressée, nettoyée), l'original gardé selon le réglage -->
    <DocumentScanner v-if="scanning" :key="attempt" :file="scanning" :mode="settings.mode" :quality-check="settings.quality_check"
                     :max-side="settings.resolution === 'high' ? 3000 : 2000" :keep-original="settings.keep_original" :attempt="attempt"
                     @done="scanned" @retake="input?.click()" @cancel="scanning = null" />
  </div>
</template>

<script setup>
import { computed, reactive, ref, useId, watch } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { authImage } from '../../composables/useAuthImage'
import { confirmDialog } from '../../composables/useDialog'
import { photoSettings } from '../../composables/usePhotoSettings'
import { date } from '../../utils/format'
import DocumentScanner from '../mobile/DocumentScanner.vue'
import Icone from '../ui/Icone.vue'

const props = defineProps({
  // billing_plan (distribution, MAD), storage, lease (location de véhicule)
  type: { type: String, required: true },
  id: { type: Number, required: true },
  // Espace du client : consultation seule, rien d'affiché sans papier
  client: { type: Boolean, default: false },
})
const emit = defineEmits(['changed'])

const uid = useId()
const papers = ref([])
const kinds = ref([])
const canManage = ref(false)
const loading = ref(false)
const loadError = ref('')
const adding = ref(false)
const form = reactive({ kind: 'signed', label: '', signed_on: '', client_visible: true })
const file = ref(null)
// Photo passée au scanner : { file, original, meta }
const photo = ref(null)
const scanning = ref(null)
const attempt = ref(0)
const input = ref(null)
const busy = ref(false)
const error = ref('')
const opening = ref(null)
const settings = computed(() => photoSettings())
// Location de véhicule : pas de client
const showsClient = computed(() => props.type !== 'lease')
const base = computed(() => `/contracts/${props.type}/${props.id}/documents`)

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await http.get(base.value)
    papers.value = data.data
    kinds.value = data.kinds
    canManage.value = !props.client && data.can_manage
  } catch (e) {
    papers.value = []
    canManage.value = false
    // Client : rien à montrer plutôt qu'une erreur
    loadError.value = props.client ? '' : apiErrorMessage(e)
  } finally {
    loading.value = false
  }
}
watch(() => [props.type, props.id], () => {
  adding.value = false
  load()
}, { immediate: true })

function startAdding() {
  Object.assign(form, { kind: 'signed', label: '', signed_on: '', client_visible: true })
  file.value = null
  photo.value = null
  error.value = ''
  adding.value = true
}

// Photo (pas un PDF) et scanner activé pour les contrats : passage au scanner avant l'envoi
function pick(e) {
  const picked = e.target.files[0]
  photo.value = null
  file.value = picked || null
  if (picked?.type.startsWith('image/') && settings.value.scan.contract) {
    attempt.value++
    scanning.value = picked
  }
}

function scanned(p) {
  scanning.value = null
  attempt.value = 0
  photo.value = p
  file.value = p.file
}

async function save() {
  if (form.kind === 'other' && !form.label.trim()) {
    error.value = 'Indiquez le nom du papier.'
    return
  }
  busy.value = true
  error.value = ''
  const body = new FormData()
  body.append('kind', form.kind)
  if (form.label.trim()) body.append('label', form.label.trim())
  if (form.signed_on) body.append('signed_on', form.signed_on)
  body.append('client_visible', showsClient.value && form.client_visible ? '1' : '0')
  body.append('file', file.value)
  if (photo.value?.original) body.append('file_original', photo.value.original, 'original.jpg')
  if (photo.value?.meta) body.append('file_meta', JSON.stringify(photo.value.meta))
  try {
    await http.post(base.value, body)
    adding.value = false
    await load()
    emit('changed', papers.value.length)
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

async function openFile(d, original = false) {
  opening.value = original ? null : d.id
  const src = await authImage(`/contract-documents/${d.id}/file${original ? '?original=1' : ''}`).catch(() => null)
  opening.value = null
  if (src) window.open(src, '_blank')
}

async function remove(d) {
  if (!(await confirmDialog(`Supprimer ce papier (${d.name}) ? Le fichier sera effacé.`))) return
  try {
    await http.delete(`/contract-documents/${d.id}`)
    await load()
    emit('changed', papers.value.length)
  } catch (e) {
    loadError.value = apiErrorMessage(e)
  }
}
</script>
