<template>
  <div v-if="slip" class="slip-page mx-auto max-w-3xl p-4">
    <div class="no-print mb-4 flex flex-wrap items-center gap-2">
      <button class="btn-primary" @click="print"><Icone nom="imprimer" />Imprimer</button>
      <button class="btn-secondary" @click="$router.back()">← Retour</button>
      <span class="text-sm text-slate-600">Format A4 · à faire signer par le client à la remise des décharges</span>
    </div>

    <div class="space-y-4 border border-black bg-white p-6 text-black">
      <header class="flex items-start justify-between gap-4">
        <div>
          <p class="text-sm">{{ slip.company }}</p>
          <h1 class="text-2xl font-bold">Bon de remise des décharges</h1>
          <p class="font-mono text-lg">{{ slip.reference }}</p>
        </div>
        <div class="text-right text-sm">
          <p>Établi le {{ dateTime(slip.created_at) }}</p>
          <p v-if="slip.created_by">par {{ slip.created_by }}</p>
          <p :class="['mt-1 inline-block rounded px-2 py-0.5 text-xs font-semibold', slip.status === 'handed' ? 'bg-emerald-100' : slip.status === 'cancelled' ? 'bg-slate-200' : 'bg-amber-100']">{{ slip.status_label }}</p>
        </div>
      </header>

      <section class="grid grid-cols-2 gap-4 border-t border-black pt-3 text-sm">
        <div>
          <p class="text-xs uppercase">Client</p>
          <p class="font-semibold">{{ slip.merchant.business_name }}</p>
          <p>{{ slip.merchant.phone }}</p>
          <p>{{ [slip.merchant.zone, slip.merchant.address].filter(Boolean).join(' · ') }}</p>
        </div>
        <div>
          <p class="text-xs uppercase">Livreur</p>
          <p class="font-semibold">{{ slip.courier?.name || 'Remise à l\'agence' }}</p>
          <p>{{ slip.courier?.phone }}</p>
        </div>
      </section>

      <table class="w-full border-collapse text-sm">
        <thead>
          <tr class="border-y border-black text-left">
            <th class="py-1 pr-2">#</th><th class="py-1 pr-2">Course</th><th class="py-1 pr-2">Destinataire</th><th class="py-1 pr-2">Livrée le</th><th class="py-1">Reçue par</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(o, i) in slip.orders" :key="o.id" class="border-b border-slate-300">
            <td class="py-1 pr-2">{{ i + 1 }}</td>
            <td class="py-1 pr-2 font-mono">{{ o.tracking_code }}</td>
            <td class="py-1 pr-2">{{ o.recipient_name || o.recipient_phone }} <span v-if="o.zone" class="text-xs">({{ o.zone }})</span><span v-if="o.discharge_note" class="block text-xs">{{ o.discharge_note }}</span></td>
            <td class="py-1 pr-2 whitespace-nowrap">{{ o.delivered_at ? dateTime(o.delivered_at) : '—' }}</td>
            <td class="py-1">{{ o.received_by_name || '—' }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr class="font-semibold"><td colspan="5" class="py-1">{{ slip.orders.length }} décharge{{ slip.orders.length > 1 ? 's' : '' }} signée{{ slip.orders.length > 1 ? 's' : '' }}</td></tr>
        </tfoot>
      </table>

      <p v-if="slip.notes" class="text-sm">Note : {{ slip.notes }}</p>

      <!-- Remise -->
      <section class="grid grid-cols-2 gap-6 border-t border-black pt-3 text-sm">
        <div>
          <p class="text-xs uppercase">Reçu par</p>
          <p v-if="slip.received_by_name" class="font-semibold">{{ slip.received_by_name }}</p>
          <p v-else class="h-8 border-b border-black" />
          <p class="mt-2 text-xs uppercase">Date de remise</p>
          <p v-if="slip.handed_at">{{ dateTime(slip.handed_at) }}</p>
          <p v-else class="h-8 border-b border-black" />
        </div>
        <div>
          <p class="text-xs uppercase">Signature du client</p>
          <img v-if="signature" :src="signature" alt="Signature du client" class="h-28 object-contain">
          <div v-else class="h-28 border border-black" />
        </div>
      </section>
      <img v-if="photo" :src="photo" alt="Photo du bon signé" class="no-print max-h-64 rounded border">
    </div>

    <!-- Le client vient chercher ses décharges à l'agence : l'équipe enregistre la remise -->
    <form v-if="canHandOver" class="no-print card mt-4 space-y-3 p-4" @submit.prevent="handOver">
      <h2 class="font-semibold">Remise au client à l'agence</h2>
      <div>
        <label class="label" for="dh-name">Nom de la personne qui reçoit *</label>
        <input id="dh-name" v-model="form.received_by_name" class="input" required maxlength="120" autocomplete="off">
      </div>
      <div>
        <p class="label">Signature du client *</p>
        <SignaturePad v-model="form.signature" />
      </div>
      <p v-if="formError" class="text-sm text-red-600">{{ formError }}</p>
      <button class="btn-primary" :disabled="busy || !form.received_by_name || !form.signature"><Icone nom="valider" />Enregistrer la remise</button>
    </form>
  </div>
  <p v-else-if="error" class="p-4 text-red-600">{{ error }}</p>
  <p v-else class="p-4">Chargement…</p>
</template>

<script setup>
import Icone from '../components/ui/Icone.vue'
import SignaturePad from '../components/mobile/SignaturePad.vue'
import { printPage } from '../native/print'
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import http, { apiErrorMessage } from '../bootstrap/axios'
import { authImage } from '../composables/useAuthImage'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toasts'
import { dateTime } from '../utils/format'

const route = useRoute()
const auth = useAuthStore()
const toasts = useToastStore()
const slip = ref(null)
const signature = ref(null)
const photo = ref(null)
const error = ref('')
const form = reactive({ received_by_name: '', signature: null })
const busy = ref(false)
const formError = ref('')
// Équipe de l'agence (droit de dispatch) : enregistre la remise faite à l'agence
const canHandOver = computed(() => slip.value?.status === 'open' && !auth.user?.merchant_id && !auth.user?.courier && auth.can('orders.dispatch'))

function print() {
  printPage('Bon de remise des décharges').catch(() => {})
}

async function load() {
  slip.value = (await http.get(`/discharge-slips/${route.params.id}`)).data.data
  ;[signature.value, photo.value] = await Promise.all([authImage(slip.value.signature_url), authImage(slip.value.photo_url)])
}

async function handOver() {
  busy.value = true
  formError.value = ''
  try {
    await http.post(`/discharge-slips/${slip.value.id}/hand-over`, { received_by_name: form.received_by_name, signature: form.signature })
    toasts.success('Remise des décharges enregistrée.')
    await load()
  } catch (e) {
    formError.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    await load()
  } catch (e) {
    error.value = apiErrorMessage(e, 'Bon de remise introuvable.')
  }
})
</script>

<style>
@media print {
  .no-print { display: none; }
  .slip-page { padding: 0; max-width: none; }
  @page { size: A4; margin: 1.5cm; }
}
</style>
