<template>
  <div v-if="slip" class="space-y-4">
    <section class="m-card space-y-1 p-4">
      <p class="text-xs text-slate-600">Bon de remise des décharges {{ slip.reference }}</p>
      <p class="text-lg font-semibold"><Icone nom="marchand" taille="normale" class="inline" /> {{ slip.merchant.business_name }}</p>
      <a :href="telLink(slip.merchant.phone)" class="text-blue-600">{{ slip.merchant.phone }}</a>
      <p class="text-sm text-slate-600">{{ [slip.merchant.zone, slip.merchant.address].filter(Boolean).join(' · ') }}</p>
    </section>

    <p v-if="slip.status !== 'open'" class="rounded-xl bg-emerald-50 p-4 text-emerald-900">
      <Icone nom="livre" taille="normale" class="inline" /> {{ slip.status_label }}<span v-if="slip.handed_at"> le {{ dateTime(slip.handed_at) }}, reçu par {{ slip.received_by_name }}</span>.
    </p>

    <form v-else class="space-y-4" @submit.prevent="submit">
      <section class="space-y-2">
        <h2 class="font-semibold">Décharges remises ({{ selected.length }} / {{ slip.orders.length }})</h2>
        <div class="m-card divide-y">
          <label v-for="o in slip.orders" :key="o.id" class="flex items-center gap-3 p-4">
            <input v-model="selected" type="checkbox" :value="o.id" class="h-5 w-5">
            <span class="min-w-0 flex-1">
              <span class="block truncate font-medium">{{ o.recipient_name || o.recipient_phone }}</span>
              <span class="block text-xs text-slate-600">{{ o.tracking_code }}<span v-if="o.received_by_name"> · signée par {{ o.received_by_name }}</span></span>
            </span>
          </label>
        </div>
        <p v-if="selected.length < slip.orders.length" class="text-sm text-amber-700">Les décharges décochées restent à rendre et sortent de ce bon.</p>
      </section>

      <div>
        <label class="m-label" for="dh-name">Nom de la personne qui reçoit *</label>
        <input id="dh-name" v-model="form.received_by_name" class="m-input" required maxlength="120" autocomplete="off">
      </div>

      <div>
        <p class="m-label">Signature du client</p>
        <SignaturePad v-model="form.signature" />
      </div>

      <div>
        <p class="m-label">Ou photo du bon signé</p>
        <PhotoCapture class="m-btn-secondary" scan="returns" @captured="form.photo = $event">
          <Icone :nom="form.photo ? 'valider' : 'photo'" />{{ form.photo ? 'Photo prise (en reprendre une)' : 'Photographier le bon signé' }}
        </PhotoCapture>
      </div>

      <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
      <button class="m-btn-primary" :disabled="busy || !selected.length || !form.received_by_name || (!form.signature && !form.photo)">
        <Icone nom="valider" />Valider la remise de {{ selected.length }} décharge{{ selected.length > 1 ? 's' : '' }}
      </button>
    </form>
  </div>
  <p v-else-if="error" class="py-8 text-center text-red-600">{{ error }}</p>
  <p v-else class="py-10 text-center text-slate-400">Chargement…</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import PhotoCapture from '../../components/mobile/PhotoCapture.vue'
import SignaturePad from '../../components/mobile/SignaturePad.vue'
import { currentPosition } from '../../composables/useGeolocation'
import { useToastStore } from '../../stores/toasts'
import { dateTime, telLink } from '../../utils/format'

/** Décharges signées d'un client, rapportées par le livreur : remise contre signature (ou photo du bon signé). */
const route = useRoute()
const router = useRouter()
const toasts = useToastStore()
const slip = ref(null)
const selected = ref([])
const form = reactive({ received_by_name: '', signature: null, photo: null })
const busy = ref(false)
const error = ref('')

async function submit() {
  busy.value = true
  error.value = ''
  try {
    const body = new FormData()
    body.append('received_by_name', form.received_by_name)
    if (form.signature) body.append('signature', form.signature)
    if (form.photo) body.append('photo', form.photo.file, 'remise.jpg')
    if (selected.value.length < slip.value.orders.length) selected.value.forEach((id) => body.append('order_ids[]', id))
    const position = await currentPosition().catch(() => null)
    if (position) Object.entries(position).forEach(([k, v]) => body.append(k, v))
    await http.post(`/discharge-slips/${slip.value.id}/hand-over`, body)
    toasts.success(`${selected.value.length} décharge${selected.value.length > 1 ? 's' : ''} rendue${selected.value.length > 1 ? 's' : ''} à ${slip.value.merchant.business_name}.`)
    router.push('/livreur')
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    slip.value = (await http.get(`/discharge-slips/${route.params.id}`)).data.data
    selected.value = slip.value.orders.map((o) => o.id)
  } catch (e) {
    error.value = apiErrorMessage(e, 'Bon de remise introuvable.')
  }
})
</script>
