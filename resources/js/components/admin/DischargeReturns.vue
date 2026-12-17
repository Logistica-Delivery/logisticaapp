<template>
  <!-- Décharges signées à rendre aux clients (distribution, MAD) : regroupées sur un bon de remise -->
  <section v-if="loaded && (candidates.length || slips.length)" class="space-y-3">
    <div>
      <h2 class="flex items-center gap-1.5 font-semibold"><Icone nom="decharge" taille="petite" />Décharges à rendre ({{ candidateCount }})</h2>
      <p class="text-sm text-slate-600">
        Décharges signées par les destinataires, rapportées par les livreurs. Regroupez celles d'un client sur un bon de remise :
        le livreur choisi les lui rapporte et le fait signer ; sans livreur, le client vient les chercher à l'agence.
      </p>
    </div>
    <div v-for="g in candidates" :key="g.merchant.id" class="card">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b p-4">
        <div>
          <p class="flex items-center gap-1.5 font-semibold"><Icone nom="clients" taille="petite" />{{ g.merchant.business_name }}</p>
          <p class="text-sm text-slate-600">{{ g.merchant.phone }} · {{ [g.merchant.zone, g.merchant.address].filter(Boolean).join(' · ') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <SearchSelect
            v-model="courierFor[g.merchant.id]" input-class="input w-auto min-w-[14rem]" placeholder="Livreur (facultatif)…" :empty-value="null" :aria-label="`Livreur pour les décharges de ${g.merchant.business_name}`"
            :options="couriers.map((c) => ({ value: c.id, label: c.name, hint: c.is_available ? '' : 'indisponible', search: c.phone }))"
          />
          <button class="btn-primary" :disabled="!selectedOf(g).length || busy" @click="create(g)"><Icone nom="bon-retour" /> Bon de remise ({{ selectedOf(g).length }})</button>
        </div>
      </header>
      <table class="w-full text-sm">
        <tbody class="divide-y">
          <tr v-for="o in g.orders" :key="o.id">
            <td class="w-8 p-2"><input v-model="selected" type="checkbox" :value="o.id" :aria-label="`Décharge ${o.tracking_code}`"></td>
            <td class="p-2"><RouterLink :to="`/admin/courses/${o.id}`" class="font-mono text-blue-700">{{ o.tracking_code }}</RouterLink></td>
            <td class="p-2">{{ o.recipient_name || o.recipient_phone }} <span class="text-xs text-slate-600">{{ o.zone }}</span></td>
            <td class="p-2 text-xs">Livrée le {{ dateTime(o.delivered_at) }}<span v-if="o.received_by_name"> · reçue par {{ o.received_by_name }}</span></td>
            <td class="p-2 text-xs"><span v-if="o.delivery_courier" class="inline-flex items-center gap-1 text-amber-700"><Icone nom="en-main" taille="petite" /> chez {{ o.delivery_courier.name }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="!candidates.length" class="card p-4 text-center text-slate-600">Aucune décharge à rendre.</p>

    <div v-if="slips.length" class="card">
      <h3 class="border-b p-4 font-semibold">Bons de remise des décharges (30 derniers jours)</h3>
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-600">
          <tr><th class="p-2">Bon</th><th class="p-2">Client</th><th class="p-2">Livreur</th><th class="p-2">Décharges</th><th class="p-2">État</th><th /></tr>
        </thead>
        <tbody class="divide-y">
          <tr v-for="s in slips" :key="s.id">
            <td class="p-2 font-mono text-xs">{{ s.reference }}<div class="text-slate-600">{{ dateTime(s.created_at) }}</div></td>
            <td class="p-2">{{ s.merchant?.business_name }}</td>
            <td class="p-2">{{ s.courier?.name || 'À l\'agence' }}</td>
            <td class="p-2">{{ s.orders_count }}</td>
            <td class="p-2">
              <span :class="['rounded-full px-2 py-0.5 text-xs', s.status === 'handed' ? 'bg-emerald-100 text-emerald-800' : s.status === 'open' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-600']">{{ s.status_label }}</span>
              <div v-if="s.handed_at" class="text-xs text-slate-600">{{ dateTime(s.handed_at) }} · {{ s.received_by_name }}</div>
            </td>
            <td class="space-x-1 whitespace-nowrap p-2 text-right">
              <RouterLink :to="`/bon-de-decharges/${s.id}`" class="btn-secondary text-xs"><Icone nom="imprimer" taille="petite" /> Voir / imprimer</RouterLink>
              <button v-if="s.status === 'open'" class="btn-secondary text-xs" @click="cancel(s)">Annuler</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup>
import Icone from '../ui/Icone.vue'
import SearchSelect from '../SearchSelect.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { useActivityFilterStore } from '../../stores/activityFilter'
import { useToastStore } from '../../stores/toasts'
import { dateTime } from '../../utils/format'
import { confirmDialog } from '../../composables/useDialog'

const props = defineProps({ couriers: { type: Array, default: () => [] } })

const router = useRouter()
const toasts = useToastStore()
const activityFilter = useActivityFilterStore()
const candidates = ref([])
const slips = ref([])
const selected = ref([])
const courierFor = reactive({})
const loaded = ref(false)
const busy = ref(false)
const couriers = computed(() => props.couriers)

const candidateCount = computed(() => candidates.value.reduce((s, g) => s + g.orders.length, 0))
const selectedOf = (g) => g.orders.filter((o) => selected.value.includes(o.id)).map((o) => o.id)

async function load() {
  const { data } = await http.get('/discharge-slips', { params: activityFilter.current ? { activity: activityFilter.current } : {} })
  candidates.value = data.candidates
  slips.value = data.data
  selected.value = data.candidates.flatMap((g) => g.orders.map((o) => o.id))
  // Par défaut : le livreur qui a livré le plus de ces décharges (il les a en main)
  for (const g of data.candidates) {
    if (courierFor[g.merchant.id] !== undefined) continue
    const holders = g.orders.filter((o) => o.delivery_courier).map((o) => o.delivery_courier.id)
    courierFor[g.merchant.id] = holders.length ? holders.sort((a, b) => holders.filter((x) => x === b).length - holders.filter((x) => x === a).length)[0] : null
  }
  loaded.value = true
}
watch(() => activityFilter.current, () => load())

async function create(g) {
  busy.value = true
  try {
    const { data } = await http.post('/discharge-slips', { merchant_id: g.merchant.id, courier_id: courierFor[g.merchant.id] || null, order_ids: selectedOf(g) })
    toasts.success(`Bon ${data.data.reference} créé : ${data.data.orders_count} décharge${data.data.orders_count > 1 ? 's' : ''}.`)
    router.push(`/bon-de-decharges/${data.data.id}`)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function cancel(s) {
  if (!(await confirmDialog(`Annuler le bon ${s.reference} ? Les décharges redeviennent à rendre.`))) return
  try {
    await http.post(`/discharge-slips/${s.id}/cancel`)
    load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

onMounted(load)
</script>
