<template>
  <!-- Modification rapide d'une cellule de la liste : clic sur la valeur, Entrée enregistre, Échap annule -->
  <button
    v-if="editable" ref="trigger" type="button"
    :class="['group/quick relative -mx-1 rounded px-1 py-0.5 text-left hover:bg-amber-50 hover:ring-1 hover:ring-amber-300 focus-visible:ring-2 focus-visible:ring-amber-400', open ? 'bg-amber-50 ring-1 ring-amber-300' : '']"
    :title="`Modifier ${LABELS[kind]}`" :aria-label="`Modifier ${LABELS[kind]} de ${order.tracking_code}`" aria-haspopup="dialog" :aria-expanded="open"
    @click.stop="show"
  >
    <slot />
    <Icone nom="modifier" taille="petite" class="absolute -right-1 -top-2 rounded-full bg-amber-100 p-0.5 text-amber-900 ring-1 ring-amber-300 opacity-0 group-hover/quick:opacity-100 group-focus-visible/quick:opacity-100" />
  </button>
  <span v-else :title="reason || undefined"><slot /></span>

  <Teleport to="body">
    <template v-if="open">
      <div class="fixed inset-0 z-40" @click.stop="cancel" />
      <form
        ref="panel" class="fixed z-50 w-80 max-w-[calc(100vw-1rem)] space-y-3 rounded-xl bg-white p-3 text-sm shadow-xl ring-1 ring-slate-200"
        :style="position" role="dialog" :aria-label="`Modifier ${LABELS[kind]}`" novalidate
        @submit.prevent="save" @click.stop
      >
        <p class="text-xs text-slate-600"><span class="font-mono">{{ order.tracking_code }}</span> · {{ LABELS[kind] }}</p>

        <template v-if="kind === 'recipient'">
          <div><label class="label" :for="`${uid}-name`">Nom</label><input :id="`${uid}-name`" v-model="draft.recipient_name" class="input" maxlength="255"></div>
          <div><label class="label" :for="`${uid}-phone`">Téléphone</label><input :id="`${uid}-phone`" v-model="draft.recipient_phone" class="input" inputmode="tel" autocomplete="off"></div>
        </template>

        <template v-else-if="kind === 'place'">
          <CommuneQuartier :id="`${uid}-zone`" v-model="draft.delivery_zone_id" :zones="zones" required stacked commune-label="Commune ou ville de livraison" @added="(z) => zones.push(z)" />
          <div><label class="label" :for="`${uid}-address`">Adresse</label><input :id="`${uid}-address`" v-model="draft.delivery_address" class="input" maxlength="500"></div>
          <p v-if="draft.delivery_zone_id === null" class="text-xs text-amber-800">Quartier pas encore choisi : la course garde son lieu actuel ({{ order.delivery.zone_name }}).</p>
          <p v-else-if="!order.billed_monthly" class="text-xs text-slate-600">Changer de lieu recalcule les frais de livraison.</p>
        </template>

        <template v-else-if="kind === 'date'">
          <div><label class="label" :for="`${uid}-date`">Jour de livraison</label><input :id="`${uid}-date`" v-model="draft.delivery_scheduled_date" type="date" class="input"></div>
          <div>
            <label class="label" :for="`${uid}-slot`">Créneau</label>
            <select :id="`${uid}-slot`" v-model="draft.delivery_time_slot" class="input">
              <option :value="null">Indifférent</option>
              <option v-for="s in TIME_SLOTS" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
          </div>
        </template>

        <template v-else>
          <div><label class="label" :for="`${uid}-items`">Montant des articles à encaisser (F)</label><input :id="`${uid}-items`" v-model.number="draft.items_amount" type="number" min="0" step="50" inputmode="numeric" class="input"></div>
          <div>
            <label class="label" :for="`${uid}-payer`">Frais de livraison payés par</label>
            <select :id="`${uid}-payer`" v-model="draft.fee_payer" class="input">
              <option value="merchant">Le client (déduits du reversement)</option>
              <option value="recipient">Le destinataire (ajoutés à l'encaissement)</option>
            </select>
          </div>
          <p class="text-xs text-slate-600">Frais de livraison : {{ money(order.amounts.total_fees) }}</p>
        </template>

        <p v-if="error" class="field-error" role="alert">{{ error }}</p>
        <div class="flex items-center justify-between gap-2">
          <button type="button" class="text-xs font-medium text-blue-700 hover:underline" @click="more">Tous les champs…</button>
          <div class="flex gap-2">
            <button type="button" class="btn-secondary" :disabled="saving" @click="cancel">Annuler</button>
            <button type="submit" class="btn-primary" :disabled="saving">{{ saving ? '…' : 'Enregistrer' }}</button>
          </div>
        </div>
      </form>
    </template>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { useAuthStore } from '../../stores/auth'
import { money } from '../../utils/format'
import { canEditOrder, editZones, lockedReason, orderEditChanges, orderEditValues, TIME_SLOTS, useEditZones } from '../../utils/orderEdit'
import CommuneQuartier from '../CommuneQuartier.vue'
import Icone from '../ui/Icone.vue'

const FIELDS = {
  recipient: ['recipient_name', 'recipient_phone'],
  place: ['delivery_zone_id', 'delivery_address'],
  date: ['delivery_scheduled_date', 'delivery_time_slot'],
  amount: ['items_amount', 'fee_payer'],
}
const LABELS = { recipient: 'le destinataire', place: 'le lieu de livraison', date: 'le jour de livraison', amount: 'le montant à encaisser' }

const props = defineProps({
  order: { type: Object, required: true },
  kind: { type: String, required: true, validator: (k) => ['recipient', 'place', 'date', 'amount'].includes(k) },
})
// saved : la course à jour et les anciennes valeurs des champs changés (pour « Annuler ») ; more : ouvrir le formulaire complet
const emit = defineEmits(['saved', 'more', 'refreshed'])

const auth = useAuthStore()
const uid = `quick-${props.kind}-${props.order.id}`
// Zones : chargées au premier lieu modifié
const zones = editZones

// Champ verrouillé (colis déjà récupéré) ou course facturée au mois : pas de modification rapide
const reason = computed(() => props.order.edit?.reason || FIELDS[props.kind].map((f) => lockedReason(props.order, f)).find(Boolean) || null)
const editable = computed(() => canEditOrder(props.order, auth) && !reason.value && !(props.kind === 'amount' && props.order.billed_monthly))

const open = ref(false)
const saving = ref(false)
const error = ref('')
const draft = reactive({})
const trigger = ref(null)
const panel = ref(null)
const position = ref({})

// Sous la cellule ; au-dessus quand la place manque en bas de l'écran
function place() {
  const r = trigger.value.getBoundingClientRect()
  const left = `${Math.max(8, Math.min(r.left, window.innerWidth - 328))}px`
  position.value = window.innerHeight - r.bottom < 340 && r.top > window.innerHeight - r.bottom
    ? { left, bottom: `${window.innerHeight - r.top + 4}px` }
    : { left, top: `${r.bottom + 4}px` }
}

async function show() {
  if (props.kind === 'place') useEditZones()
  Object.keys(draft).forEach((k) => delete draft[k])
  Object.assign(draft, orderEditValues(props.order, FIELDS[props.kind]))
  error.value = ''
  place()
  open.value = true
  window.addEventListener('resize', cancel)
  window.addEventListener('scroll', onScroll, true)
  window.addEventListener('keydown', onKey, true)
  await nextTick()
  panel.value?.querySelector('input, select, button')?.focus()
}

function cancel() {
  open.value = false
  window.removeEventListener('resize', cancel)
  window.removeEventListener('scroll', onScroll, true)
  window.removeEventListener('keydown', onKey, true)
}
// La page défile sous la fenêtre : elle se referme (le défilement d'une liste de choix à l'intérieur ne compte pas)
function onScroll(e) {
  if (!panel.value?.contains(e.target)) cancel()
}
// Échap ferme la fenêtre, où que soit le curseur (une liste de choix ouverte se ferme d'abord)
function onKey(e) {
  if (e.key !== 'Escape' || panel.value?.querySelector('[role=listbox]')) return
  e.stopPropagation()
  cancel()
}
onBeforeUnmount(cancel)

function more() {
  cancel()
  emit('more', props.order)
}

async function save() {
  if (saving.value) return
  const changes = orderEditChanges(props.order, draft)
  if (!Object.keys(changes).length) return cancel()
  const before = orderEditValues(props.order, Object.keys(changes))
  saving.value = true
  error.value = ''
  try {
    const { data } = await http.patch(`/orders/${props.order.id}`, { ...changes, expected: before })
    cancel()
    emit('saved', data.data, before)
  } catch (e) {
    error.value = apiErrorMessage(e)
    // Modifiée par quelqu'un d'autre entre-temps : la ligne reprend la course à jour
    if (e.response?.data?.errors?.stale) {
      const fresh = await http.get(`/orders/${props.order.id}`).catch(() => null)
      if (fresh) emit('refreshed', fresh.data.data)
    }
  } finally {
    saving.value = false
  }
}
</script>
