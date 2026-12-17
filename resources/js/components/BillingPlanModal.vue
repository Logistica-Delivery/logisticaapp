<template>
  <!-- inline : affiché dans la fiche du client (onglet Contrat), sans fenêtre -->
  <component :is="inline ? 'div' : Modal" v-bind="inline ? {} : { open, title: `Contrat · ${merchant?.business_name || ''}` }" @close="$emit('close')">
    <div class="space-y-4">
      <p class="text-sm text-slate-600">
        Sans formule, le client paie ses courses une à une (frais déduits de ses reversements). Avec une formule, ses courses
        passent sur sa <strong>facture du mois</strong>, payée à part.
      </p>

      <p v-if="loading" class="text-slate-600 text-sm">Chargement…</p>

      <ul v-else-if="plans.length" class="divide-y rounded border text-sm">
        <li v-for="p in plans" :key="p.id" class="p-3 space-y-1">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-medium">{{ p.formula_label }}</span>
            <span :class="isCurrent(p) ? 'text-emerald-700' : 'text-slate-600'">
              {{ isCurrent(p) ? 'En cours' : p.starts_on > today() ? 'À venir' : 'Terminée' }} · du {{ date(p.starts_on) }}{{ p.ends_on ? ` au ${date(p.ends_on)}` : '' }}
            </span>
          </div>
          <p class="text-slate-600">{{ p.summary }}</p>
          <p v-if="p.cheque_price || p.extra_kg_price" class="text-slate-600">
            <template v-if="p.cheque_price">Chèque : {{ money(p.cheque_price) }}</template>
            <template v-if="p.cheque_price && p.extra_kg_price"> · </template>
            <template v-if="p.extra_kg_price">kg au-delà de 5 kg : {{ money(p.extra_kg_price) }}</template>
          </p>
          <p v-if="p.has_forfait" class="text-slate-600">
            Zones du forfait : {{ p.zones?.length ? zoneNames(p.zones) : 'communes « Forfait » (Réglages › Zones)' }}
          </p>
          <p v-if="p.internal_delay_hours" class="text-slate-600">Délai interne : {{ p.internal_delay_hours }} h (équipe)</p>
          <p v-if="p.couriers?.length" class="text-slate-600">Livreurs mis à disposition : {{ p.couriers.map((c) => c.name).join(', ') }}</p>
          <p v-if="p.effective_options" class="text-slate-600">{{ describeOptions(p) }}</p>
          <div v-if="canManage && !p.ends_on" class="flex flex-wrap gap-3 pt-1">
            <button type="button" class="text-blue-600" @click="endPlan(p)">Terminer…</button>
            <button v-if="p.has_forfait" type="button" class="text-blue-600" @click="editZones(p)">Changer les zones</button>
            <button type="button" class="text-blue-600" @click="editInternalDelay(p)">Délai interne…</button>
            <button v-if="p.formula === 'mad_contract'" type="button" class="text-blue-600" @click="editCouriers(p)">Changer les livreurs</button>
            <button type="button" class="text-blue-600" @click="editOptions(p)">Réglages…</button>
          </div>
          <ContractPapers :id="p.id" type="billing_plan" class="pt-2" />
        </li>
      </ul>
      <p v-else class="text-sm text-slate-600">Aucune formule : courses ordinaires.</p>

      <form v-if="canManage" class="space-y-3 border-t pt-3" @submit.prevent="save">
        <h3 class="font-semibold">{{ editing ? EDIT_TITLES[editMode] : 'Nouveau contrat' }}</h3>
        <div v-if="error" class="rounded bg-red-50 border border-red-200 text-red-700 text-sm px-3 py-2">{{ error }}</div>

        <template v-if="!editing">
          <div>
            <label class="label" for="bp-formula">Formule</label>
            <select id="bp-formula" v-model="form.formula" class="input">
              <option v-for="f in formulas" :key="f.value" :value="f.value">{{ f.label }}</option>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <!-- Lot ponctuel : nombre de colis, prix global ou prix de la grille, date limite -->
            <template v-if="isLot">
              <div class="col-span-2"><label class="label" for="bp-lot-label">Nom du lot</label><input id="bp-lot-label" v-model="form.lot_label" class="input" maxlength="100" placeholder="Ex. : Cartes de vœux 2027"></div>
              <div><label class="label" for="bp-lot-qty">Nombre de colis *</label><input id="bp-lot-qty" v-model.number="form.lot_quantity" type="number" min="1" class="input" required></div>
              <div>
                <p class="label">Prix</p>
                <div class="flex gap-3 text-sm pt-2">
                  <label class="flex items-center gap-1"><input v-model="lotPriced" type="radio" :value="true"> Prix global</label>
                  <label class="flex items-center gap-1"><input v-model="lotPriced" type="radio" :value="false"> Prix de la grille</label>
                </div>
              </div>
              <div v-if="lotPriced"><label class="label" for="bp-lot-price">Prix du lot (F) *</label><input id="bp-lot-price" v-model.number="form.lot_price" type="number" min="0" class="input" required></div>
              <div><label class="label" for="bp-lot-due">À distribuer avant le</label><input id="bp-lot-due" v-model="form.lot_due_on" type="date" class="input" :min="form.starts_on"></div>
              <p class="col-span-2 text-xs text-slate-600">
                {{ lotPriced ? 'Le prix du lot est facturé le mois où il commence.' : 'Chaque colis au prix unitaire de la grille (commune ou négociée), selon sa destination et son délai.' }}
                Au-delà du nombre de colis prévu, chaque colis en plus au prix unitaire. Plusieurs lots peuvent courir en même temps,
                à côté du contrat du mois ; le tout passe sur la facture du mois.
              </p>
            </template>
            <template v-if="hasForfait">
              <div><label class="label" for="bp-fee">Forfait mensuel (F)</label><input id="bp-fee" v-model.number="form.monthly_fee" type="number" min="0" class="input" required></div>
              <div>
                <label class="label" for="bp-qty">Courses incluses par mois</label>
                <input id="bp-qty" v-model.number="form.included_quantity" type="number" min="0" class="input" required>
              </div>
              <div>
                <label class="label" for="bp-over">{{ form.formula === 'mad_contract' ? 'Prix d\'une course en plus (F)' : 'Prix d\'une course en plus à Abidjan (F)' }}</label>
                <input id="bp-over" v-model.number="form.overage_price" type="number" min="0" class="input">
              </div>
            </template>
            <div>
              <label class="label" for="bp-delay">{{ hasForfait ? 'Délai de livraison du contrat' : isLot ? 'Délai de livraison' : 'Délai par défaut' }}</label>
              <select id="bp-delay" v-model="form.delivery_delay" class="input">
                <option value="24h">24 h</option>
                <option value="48h">48 h</option>
                <option value="72h">72 h</option>
              </select>
            </div>
            <div v-if="form.formula === 'distribution_contract'">
              <label class="label" for="bp-cheque">Prix d'un chèque livré (F)</label>
              <input id="bp-cheque" v-model.number="form.cheque_price" type="number" min="0" class="input">
            </div>
            <div>
              <label class="label" for="bp-kg">Kilogramme au-delà de 5 kg, Abidjan (F)</label>
              <input id="bp-kg" v-model.number="form.extra_kg_price" type="number" min="0" class="input">
            </div>
            <div>
              <label class="label" for="bp-internal">Délai interne (heures, facultatif)</label>
              <input id="bp-internal" v-model.number="form.internal_delay_hours" type="number" min="1" max="2000" class="input" placeholder="Celui de l'activité">
            </div>
            <div><label class="label" for="bp-start">À partir du</label><input id="bp-start" v-model="form.starts_on" type="date" class="input" required></div>
            <div><label class="label" for="bp-end">Jusqu'au (facultatif)</label><input id="bp-end" v-model="form.ends_on" type="date" class="input" :min="form.starts_on"></div>
          </div>
          <p class="text-xs text-slate-600">
            <template v-if="!hasForfait">Prix à l'unité par délai et type d'envoi : Distribution › Tarifs (grille commune ou prix négociés du client) ; </template>
            Un nouveau contrat arrête le précédent la veille de son début.
          </p>
        </template>

        <!-- Zones du forfait : courses incluses ; au-delà, prix de la destination. Ailleurs : facturé à part -->
        <fieldset v-if="(hasForfait && !editing) || editMode === 'zones'" class="border rounded p-3 space-y-2">
          <legend class="text-sm font-medium px-1">Zones couvertes par le forfait</legend>
          <p class="text-xs text-slate-600">
            Les courses vers ces zones comptent dans les courses incluses ; au-delà, chacune au prix de sa destination
            (prix du contrat à Abidjan, tarif de la ville à l'intérieur). Vers les autres zones : facturées à part dès la première
            (tarif de la ville à l'intérieur, tarif ordinaire ailleurs).
          </p>
          <ZoneCoverage v-model="form.zone_ids" :zones="zones" />
        </fieldset>

        <!-- Réglages propres au contrat : preuve de remise, messages, réservation MAD (vide : ceux de l'entreprise) -->
        <fieldset v-if="editMode === 'options'" class="border rounded p-3 space-y-2">
          <p class="text-xs text-slate-600">Vide (« comme l'entreprise ») : le réglage de Réglages › Courses s'applique.</p>
          <ActivityOptionsFields v-model="form.options" :activity="editing.activity" :inherit="editing.default_options" />
        </fieldset>

        <fieldset v-if="(form.formula === 'mad_contract' && !editing) || editMode === 'couriers'" class="border rounded p-3 space-y-2">
          <legend class="text-sm font-medium px-1">Livreurs mis à disposition</legend>
          <p class="text-xs text-slate-600">Les courses du client leur sont confiées (ramassage et livraison), au moins chargé des disponibles.</p>
          <label v-for="c in couriers" :key="c.id" class="flex items-center gap-2 text-sm">
            <input v-model="form.courier_ids" type="checkbox" :value="c.id"> {{ c.user?.name || c.name }}
          </label>
          <p v-if="!couriers.length" class="text-sm text-slate-600">Aucun livreur.</p>
        </fieldset>

        <div v-if="!editing"><label class="label" for="bp-notes">Notes (référence du contrat…)</label><input id="bp-notes" v-model="form.notes" class="input" maxlength="1000"></div>

        <div class="flex gap-2">
          <button class="btn-primary flex-1" :disabled="saving">{{ saving ? 'Enregistrement…' : 'Enregistrer' }}</button>
          <button v-if="editing" type="button" class="btn-secondary" @click="reset">Annuler</button>
        </div>
      </form>
    </div>
  </component>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../bootstrap/axios'
import Modal from './Modal.vue'
import ContractPapers from './contracts/ContractPapers.vue'
import ActivityOptionsFields from './settings/ActivityOptionsFields.vue'
import ZoneCoverage from './ZoneCoverage.vue'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toasts'
import { date, money, today } from '../utils/format'
import { myActivities } from '../utils/activities'
import { promptDialog } from '../composables/useDialog'

// initialFormula : formule proposée d'abord (ex. lot ponctuel depuis « + Lot de colis »)
const props = defineProps({ open: Boolean, merchant: { type: Object, default: null }, initialFormula: { type: String, default: null }, inline: Boolean })
const emit = defineEmits(['close', 'saved'])

const auth = useAuthStore()
const toasts = useToastStore()
// Formules de son périmètre (un responsable distribution ne crée pas de formule MAD)
const FORMULAS = [
  { value: 'distribution_contract', activity: 'distribution', label: 'Distribution sous contrat (forfait mensuel)' },
  { value: 'distribution_lot', activity: 'distribution', label: 'Distribution ponctuelle : un lot de colis' },
  { value: 'distribution_unit', activity: 'distribution', label: 'Distribution à l\'unité (sans contrat ni quantité)' },
  { value: 'mad_contract', activity: 'mad', label: 'Mise à disposition de livreurs (MAD)' },
]
const formulas = computed(() => FORMULAS.filter((f) => myActivities(auth.user).some((a) => a.value === f.activity)))
const canManage = computed(() => auth.can('rates.manage') && formulas.value.length > 0)
const plans = ref([])
const couriers = ref([])
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const editing = ref(null)
// Modification d'un contrat en cours : 'zones' ou 'couriers'
const editMode = ref(null)
const zones = ref([])
// Zones par défaut d'un nouveau contrat : les communes marquées « Forfait »
const defaultZones = () => zones.value.filter((z) => !z.parent_id && z.in_forfait).map((z) => z.id)
const zoneNames = (list) => (list.length > 6 ? `${list.slice(0, 6).map((z) => z.name).join(', ')} et ${list.length - 6} autre(s)` : list.map((z) => z.name).join(', '))
const form = reactive({})
const hasForfait = computed(() => !['distribution_unit', 'distribution_lot'].includes(form.formula))
const isLot = computed(() => form.formula === 'distribution_lot')
// Lot : prix global (montant du lot) ou prix unitaire de la grille
const lotPriced = ref(true)

const isCurrent = (p) => p.starts_on <= today() && (!p.ends_on || p.ends_on >= today())

function reset() {
  editing.value = null
  editMode.value = null
  error.value = ''
  Object.assign(form, {
    formula: formulas.value.find((f) => f.value === props.initialFormula)?.value ?? formulas.value[0]?.value ?? 'distribution_contract', monthly_fee: 0, included_quantity: 0, overage_price: 0, delivery_delay: '24h',
    cheque_price: 0, extra_kg_price: 0, internal_delay_hours: null, lot_label: '', lot_quantity: null, lot_price: null, lot_due_on: '', starts_on: today(), ends_on: '', notes: '', courier_ids: [], zone_ids: defaultZones(), options: null,
  })
}

async function load() {
  loading.value = true
  try {
    plans.value = (await http.get(`/merchants/${props.merchant.id}/billing-plans`)).data.data
    if (canManage.value && !couriers.value.length) couriers.value = (await http.get('/couriers')).data.data
    if (canManage.value && !zones.value.length) {
      zones.value = (await http.get('/zones')).data.data
      if (!editing.value) form.zone_ids = defaultZones()
    }
  } finally {
    loading.value = false
  }
}

watch(() => [props.open, props.merchant?.id], ([open]) => {
  if (open && props.merchant) {
    reset()
    load()
  }
}, { immediate: true })

function editZones(plan) {
  reset()
  editing.value = plan
  editMode.value = 'zones'
  form.formula = plan.formula
  form.zone_ids = plan.zones?.length ? plan.zones.map((z) => z.id) : defaultZones()
}

function editOptions(plan) {
  reset()
  editing.value = plan
  editMode.value = 'options'
  form.formula = plan.formula
  form.options = { ...(plan.options || {}) }
}

const EDIT_TITLES = { zones: 'Zones couvertes par le forfait', couriers: 'Livreurs mis à disposition', options: 'Réglages du contrat' }
const DAY_SHORT = ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim']
// « Preuve : nom, signature · WhatsApp au destinataire · réservé lun–ven 08:00–17:00 »
function describeOptions(plan) {
  const o = plan.effective_options
  const proofs = [o.proof_name && 'nom', o.proof_signature && 'signature', (o.proof_photo || o.receipt_label) && (o.receipt_label ? 'accusé de réception (photo)' : 'photo')].filter(Boolean)
  const parts = [`Preuve : ${proofs.length ? proofs.join(', ') : 'aucune'}`, o.notify_recipient ? 'WhatsApp au destinataire' : 'pas de message au destinataire']
  if (plan.formula === 'mad_contract') {
    const days = o.mad_days.length === 7 ? 'tous les jours' : o.mad_days.map((d) => DAY_SHORT[d - 1]).join(', ')
    parts.push(`${o.mad_exclusive ? 'réservé' : 'non réservé'} ${days}${o.mad_from ? ` ${o.mad_from}–${o.mad_to}` : ''}`)
  }
  return parts.join(' · ')
}

function editCouriers(plan) {
  reset()
  editing.value = plan
  editMode.value = 'couriers'
  form.formula = plan.formula
  form.courier_ids = (plan.couriers || []).map((c) => c.id)
}

// Délai interne propre au contrat (vide : celui de l'activité, Réglages › Courses)
async function editInternalDelay(plan) {
  const value = (await promptDialog('Délai interne de ce contrat, en heures (vide : celui de l\'activité) :', plan.internal_delay_hours ?? ''))
  if (value === null) return
  try {
    await http.patch(`/billing-plans/${plan.id}`, { internal_delay_hours: value.trim() === '' ? null : Number(value) })
    toasts.success('Délai interne enregistré.')
    await load()
    emit('saved')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function endPlan(plan) {
  const end = (await promptDialog('Dernier jour de la formule (AAAA-MM-JJ) :', today()))
  if (!end) return
  try {
    await http.patch(`/billing-plans/${plan.id}`, { ends_on: end })
    toasts.success('Formule terminée.')
    await load()
    emit('saved')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function save() {
  saving.value = true
  error.value = ''
  try {
    if (editing.value) {
      const changes = { zones: { zone_ids: form.zone_ids }, couriers: { courier_ids: form.courier_ids }, options: { options: form.options } }
      await http.patch(`/billing-plans/${editing.value.id}`, changes[editMode.value])
    } else {
      const payload = { ...form, ends_on: form.ends_on || null, notes: form.notes || null }
      if (form.formula !== 'mad_contract') delete payload.courier_ids
      if (!hasForfait.value) delete payload.zone_ids
      if (isLot.value) {
        Object.assign(payload, { lot_label: form.lot_label || null, lot_due_on: form.lot_due_on || null, lot_price: lotPriced.value ? form.lot_price : null })
      } else {
        for (const k of ['lot_label', 'lot_quantity', 'lot_price', 'lot_due_on']) delete payload[k]
      }
      await http.post(`/merchants/${props.merchant.id}/billing-plans`, payload)
    }
    toasts.success('Formule enregistrée.')
    reset()
    await load()
    emit('saved')
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    saving.value = false
  }
}
</script>
