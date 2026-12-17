<template>
  <div v-if="slip" class="space-y-4">
    <section class="m-card p-4 space-y-1">
      <p class="text-xs text-slate-600">Bon de retour {{ slip.reference }}</p>
      <p class="text-lg font-semibold"><Icone nom="marchand" taille="normale" class="inline" /> {{ slip.merchant.business_name }}</p>
      <a :href="telLink(slip.merchant.phone)" class="text-blue-600">{{ slip.merchant.phone }}</a>
      <p class="text-sm text-slate-600">{{ [slip.merchant.zone, slip.merchant.address].filter(Boolean).join(' · ') }}</p>
    </section>

    <p v-if="slip.status !== 'open'" class="rounded-xl bg-emerald-50 text-emerald-900 p-4">
      <Icone nom="livre" taille="normale" class="inline" /> {{ slip.status_label }}<span v-if="slip.handed_at"> le {{ dateTime(slip.handed_at) }}, reçu par {{ slip.received_by_name }}</span>.
    </p>

    <!-- Confirmation du client exigée : les colis du bon se remettent avec le QR code, comme les autres -->
    <section v-else-if="withQr" class="m-card p-4 space-y-3">
      <p class="text-slate-700">Le client confirme lui-même la remise : faites-lui scanner votre QR code pour tous ses colis, ceux de ce bon compris.</p>
      <RouterLink :to="`/livreur/retour/${slip.merchant.id}`" class="m-btn bg-action text-white"><Icone nom="valider" />Remettre au client</RouterLink>
    </section>

    <form v-else class="space-y-4" @submit.prevent="submit">
      <section class="space-y-2">
        <h2 class="font-semibold">Colis remis ({{ selected.length }} / {{ slip.orders.length }})</h2>
        <div class="m-card divide-y">
          <label v-for="o in slip.orders" :key="o.id" class="flex items-center gap-3 p-4">
            <input v-model="selected" type="checkbox" :value="o.id" class="h-5 w-5">
            <span class="flex-1 min-w-0">
              <span class="block font-medium truncate">{{ o.recipient_name || o.recipient_phone }}</span>
              <span class="block text-xs text-slate-600">{{ o.tracking_code }} · {{ o.incident || o.status_label }}</span>
            </span>
          </label>
        </div>
        <p v-if="selected.length < slip.orders.length" class="text-sm text-amber-700">Les colis décochés restent à rendre et sortent de ce bon.</p>
      </section>

      <div>
        <label class="m-label" for="ho-name">Nom de la personne qui reçoit *</label>
        <input id="ho-name" v-model="form.received_by_name" class="m-input" required maxlength="120" autocomplete="off">
      </div>

      <div>
        <p class="m-label">Signature du client</p>
        <SignaturePad v-model="form.signature" />
      </div>

      <div>
        <p class="m-label">Ou photo de la remise (bon signé)</p>
        <PhotoCapture class="m-btn-secondary" scan="returns" @captured="form.photo = $event">
          <Icone :nom="form.photo ? 'valider' : 'photo'" />{{ form.photo ? 'Photo prise (en reprendre une)' : 'Photographier le bon signé' }}
        </PhotoCapture>
      </div>

      <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
      <button class="m-btn-primary" :disabled="busy || !selected.length || !form.received_by_name || (!form.signature && !form.photo)">
        <Icone nom="valider" />Valider la remise de {{ selected.length }} colis
      </button>
    </form>
  </div>
  <p v-else-if="error" class="text-center text-red-600 py-8">{{ error }}</p>
  <p v-else class="text-center text-slate-400 py-10">Chargement…</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import PhotoCapture from '../../components/mobile/PhotoCapture.vue'
import SignaturePad from '../../components/mobile/SignaturePad.vue'
import { currentPosition } from '../../composables/useGeolocation'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { dateTime, telLink } from '../../utils/format'

const route = useRoute()
const router = useRouter()
const toasts = useToastStore()
const auth = useAuthStore()
const withQr = computed(() => !!auth.user?.company?.return_confirmation)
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
    if (form.photo) {
      body.append('photo', form.photo.file, 'remise.jpg')
      if (form.photo.original) body.append('photo_original', form.photo.original, 'original.jpg')
      if (form.photo.meta) body.append('photo_meta', JSON.stringify(form.photo.meta))
    }
    if (selected.value.length < slip.value.orders.length) selected.value.forEach((id) => body.append('order_ids[]', id))
    const position = await currentPosition().catch(() => null)
    if (position) Object.entries(position).forEach(([k, v]) => body.append(k, v))
    await http.post(`/return-slips/${slip.value.id}/hand-over`, body)
    toasts.success(`${selected.value.length} colis rendus à ${slip.value.merchant.business_name}.`)
    router.push('/livreur')
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    slip.value = (await http.get(`/return-slips/${route.params.id}`)).data.data
    selected.value = slip.value.orders.map((o) => o.id)
  } catch (e) {
    error.value = apiErrorMessage(e, 'Bon de retour introuvable.')
  }
})
</script>
