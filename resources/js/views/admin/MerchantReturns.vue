<template>
  <div class="space-y-4 max-w-6xl">
    <CoursesTabs />
    <div>
      <h1 class="text-xl font-bold">Retours clients</h1>
      <p class="text-sm text-slate-600">
        Confiez les colis à rendre d'un client à un livreur : il les rapporte ensemble et les remet en une fois.
        <template v-if="withQr">Chez le client, le livreur affiche un QR code : le client le scanne (ou confirme dans son application) et tous les colis passent « Retourné ».</template>
        <template v-else>À la remise, toutes les courses passent « Retourné ».</template>
        Besoin d'un document à imprimer ? Créez plutôt un bon de retour : le client est prévenu par WhatsApp.
      </p>
    </div>
    <!-- Activité commune aux écrans Courses -->
    <ActivityFilter note="Colis à rendre et bons de retour de cette activité seulement." />

    <ReturnHandoverReview />

    <ReturnHandoverReview />

    <!-- Colis à rendre, par marchand -->
    <section class="space-y-3">
      <h2 class="font-semibold">À rendre ({{ candidateCount }} colis)</h2>
      <div v-for="g in candidates" :key="g.merchant.id" class="card">
        <header class="flex flex-wrap items-center justify-between gap-2 p-4 border-b">
          <div>
            <p class="flex items-center gap-1.5 font-semibold"><Icone nom="clients" taille="petite" />{{ g.merchant.business_name }}</p>
            <p class="text-sm text-slate-600">{{ g.merchant.phone }} · {{ [g.merchant.zone, g.merchant.address].filter(Boolean).join(' · ') }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <SearchSelect
              v-model="courierFor[g.merchant.id]" input-class="input w-auto min-w-[14rem]" placeholder="Livreur…" :allow-empty="false" :empty-value="null" :aria-label="`Livreur pour ${g.merchant.business_name}`"
              :options="couriers.map((c) => ({ value: c.id, label: c.name, hint: `${holderCount(g, c.id) ? `a ${holderCount(g, c.id)} colis` : ''}${c.is_available ? '' : ' · indisponible'}`.replace(/^ · /, ''), search: c.phone }))"
            />
            <button class="btn-primary" :disabled="!selectedOf(g).length || !courierFor[g.merchant.id] || busy" @click="assign(g)"><Icone nom="retourner" /> Confier le retour ({{ selectedOf(g).length }} colis)</button>
            <button class="btn-secondary" :disabled="!selectedOf(g).length || !courierFor[g.merchant.id] || busy" @click="create(g)"><Icone nom="bon-retour" /> Avec un bon de retour</button>
          </div>
        </header>
        <table class="w-full text-sm">
          <tbody class="divide-y">
            <tr v-for="o in g.orders" :key="o.id">
              <td class="p-2 w-8"><input v-model="selected" type="checkbox" :value="o.id" :aria-label="`Colis ${o.tracking_code}`"></td>
              <td class="p-2"><RouterLink :to="`/admin/courses/${o.id}`" class="font-mono text-blue-700">{{ o.tracking_code }}</RouterLink></td>
              <td class="p-2">{{ o.recipient_name || o.recipient_phone }} <span class="text-xs text-slate-600">{{ o.zone }}</span></td>
              <td class="p-2 text-xs">{{ o.status_label }}<span v-if="o.incident"> · {{ o.incident }}</span></td>
              <td class="p-2 text-xs">
                <span v-if="o.return_courier" class="mr-2 inline-flex items-center gap-1 text-blue-700"><Icone nom="livreur" taille="petite" /> confié à {{ o.return_courier.name }}</span>
                <span v-if="o.held_by" class="inline-flex items-center gap-1 text-amber-700"><Icone nom="en-main" taille="petite" /> chez {{ o.held_by.name }}</span>
                <span v-else class="text-emerald-700">Au dépôt</span>
              </td>
              <td class="p-2 text-right">{{ money(o.items_amount) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="loaded && !candidates.length" class="card p-6 text-center text-slate-600"><Icone nom="bravo" class="inline" /> Aucun colis à rendre aux clients.</p>
    </section>

    <!-- Décharges signées à rendre (distribution, MAD) -->
    <DischargeReturns :couriers="couriers" />

    <!-- Bons -->
    <section class="card">
      <h2 class="font-semibold p-4 border-b">Bons de retour (30 derniers jours)</h2>
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-600">
          <tr><th class="p-2">Bon</th><th class="p-2">Client</th><th class="p-2">Livreur</th><th class="p-2">Colis</th><th class="p-2">État</th><th /></tr>
        </thead>
        <tbody class="divide-y">
          <tr v-for="s in slips" :key="s.id">
            <td class="p-2 font-mono text-xs">{{ s.reference }}<div class="text-slate-600">{{ dateTime(s.created_at) }}</div></td>
            <td class="p-2">{{ s.merchant?.business_name }}</td>
            <td class="p-2">{{ s.courier?.name }}</td>
            <td class="p-2">{{ s.orders_count }}</td>
            <td class="p-2">
              <span :class="['rounded-full px-2 py-0.5 text-xs', s.status === 'handed' ? 'bg-emerald-100 text-emerald-800' : s.status === 'open' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-600']">{{ s.status_label }}</span>
              <div v-if="s.handed_at" class="text-xs text-slate-600">{{ dateTime(s.handed_at) }} · {{ s.received_by_name }}</div>
            </td>
            <td class="p-2 text-right whitespace-nowrap space-x-1">
              <RouterLink :to="`/bon-de-retour/${s.id}`" class="btn-secondary text-xs"><Icone nom="imprimer" taille="petite" /> Voir / imprimer</RouterLink>
              <button v-if="s.status === 'open'" class="btn-secondary text-xs" @click="cancel(s)">Annuler</button>
            </td>
          </tr>
          <tr v-if="!slips.length"><td colspan="6" class="p-4 text-center text-slate-600">Aucun bon de retour.</td></tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import SearchSelect from '../../components/SearchSelect.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import CoursesTabs from '../../components/CoursesTabs.vue'
import ActivityFilter from '../../components/ActivityFilter.vue'
import { useActivityFilterStore } from '../../stores/activityFilter'
import ReturnHandoverReview from '../../components/admin/ReturnHandoverReview.vue'
import DischargeReturns from '../../components/admin/DischargeReturns.vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { dateTime, money } from '../../utils/format'
import { confirmDialog } from '../../composables/useDialog'

const router = useRouter()
const auth = useAuthStore()
const toasts = useToastStore()
// Remise confirmée par le client (QR code) : réglage de l'entreprise, activé par défaut
const withQr = computed(() => !!auth.user?.company?.return_confirmation)
const candidates = ref([])
const slips = ref([])
const couriers = ref([])
const selected = ref([])
const courierFor = reactive({})
const loaded = ref(false)
const busy = ref(false)

const candidateCount = computed(() => candidates.value.reduce((s, g) => s + g.orders.length, 0))
const selectedOf = (g) => g.orders.filter((o) => selected.value.includes(o.id)).map((o) => o.id)
const holderCount = (g, courierId) => g.orders.filter((o) => o.held_by?.id === courierId).length

// Activité choisie au-dessus (commune aux écrans Courses)
const activityFilter = useActivityFilterStore()
watch(() => activityFilter.current, () => load())

async function load() {
  const { data } = await http.get('/return-slips', { params: activityFilter.current ? { activity: activityFilter.current } : {} })
  candidates.value = data.candidates
  slips.value = data.data
  // Par défaut : les colis pas encore confiés cochés, livreur qui en a déjà le plus en main
  selected.value = data.candidates.flatMap((g) => g.orders.filter((o) => !o.return_courier).map((o) => o.id))
  for (const g of data.candidates) {
    if (courierFor[g.merchant.id]) continue
    const holders = g.orders.filter((o) => o.held_by).map((o) => o.held_by.id)
    if (holders.length) courierFor[g.merchant.id] = holders.sort((a, b) => holders.filter((x) => x === b).length - holders.filter((x) => x === a).length)[0]
  }
  loaded.value = true
}

// Confier les colis cochés au livreur choisi, sans bon : missions de retour, remise en une fois chez le client
async function assign(g) {
  busy.value = true
  try {
    const { data } = await http.post('/return-slips/assign', { merchant_id: g.merchant.id, courier_id: courierFor[g.merchant.id], order_ids: selectedOf(g) })
    const name = couriers.value.find((c) => c.id === courierFor[g.merchant.id])?.name || 'le livreur'
    const n = data.data.assigned
    toasts.success(`${n} colis confié${n > 1 ? 's' : ''} à ${name}.${withQr.value ? ` Chez ${g.merchant.business_name}, il fera scanner son QR code.` : ''}`)
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function create(g) {
  busy.value = true
  try {
    const { data } = await http.post('/return-slips', { merchant_id: g.merchant.id, courier_id: courierFor[g.merchant.id], order_ids: selectedOf(g) })
    toasts.success(`Bon ${data.data.reference} créé : ${data.data.orders_count} colis. Le client est prévenu.`)
    router.push(`/bon-de-retour/${data.data.id}`)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function cancel(s) {
  if (!(await confirmDialog(`Annuler le bon ${s.reference} ? Les missions de retour restent assignées.`))) return
  try {
    await http.post(`/return-slips/${s.id}/cancel`)
    load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

onMounted(async () => {
  load()
  couriers.value = (await http.get('/couriers')).data.data
})
</script>
