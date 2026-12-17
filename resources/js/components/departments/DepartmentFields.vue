<template>
  <!-- Départ en premier : le siège ou un département (ventilation de la facture et des quotas) -->
  <section class="card p-4 space-y-3">
    <h3 class="font-semibold">Départ</h3>
    <p class="label">D'où part la course ?<span v-if="settings.required || form.to_headquarters"> *</span></p>
    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Départ de la course">
      <button type="button" role="radio" :aria-checked="startKind === 'hq'" :disabled="!!form.to_headquarters" :class="[chip(startKind === 'hq'), 'disabled:opacity-45']" @click="startKind = 'hq'">Le siège{{ form.to_headquarters ? ' (c\'est la destination)' : '' }}</button>
      <button type="button" role="radio" :aria-checked="startKind === 'department'" :disabled="!senders.length" :class="[chip(startKind === 'department'), 'disabled:opacity-45']" @click="startKind = 'department'">Un département</button>
    </div>
    <div v-if="startKind === 'department'">
      <label class="label" for="dep-from">Département de départ *</label>
      <select id="dep-from" v-model="form.department_id" class="input" required>
        <option :value="null" disabled>Choisir…</option>
        <option v-for="d in senders" :key="d.id" :value="d.id" :disabled="d.id === form.to_department_id">{{ d.label }}{{ quotaText(d) }}</option>
      </select>
      <p v-if="sender?.location" class="mt-1 text-xs text-slate-600"><Icone nom="entreprise" taille="petite" class="inline align-text-bottom" /> {{ sender.location }}<template v-if="sender.own_address"> · collecte à son adresse ({{ sender.pickup_zone_name }})</template></p>
    </div>
    <p v-if="!startKind && (settings.required || scope)" class="text-xs text-amber-700">Choisissez le départ : le siège ou un département.</p>
    <p v-if="errors.department_id" class="field-error">{{ errors.department_id[0] }}</p>
  </section>

  <!-- Client à départements (back-office) : qui demande, pour qui (le siège, un département, une autre personne) ;
       le départ (le siège ou un département) a sa carte à part -->
  <section class="card p-4 space-y-4">
    <h3 class="font-semibold">La demande</h3>
    <div v-if="settings.requested_by !== 'off'">
      <label class="label" for="dep-by">Demandé par<span v-if="settings.requested_by === 'required'"> *</span></label>
      <input id="dep-by" v-model="form.requested_by" class="input" maxlength="120" :required="settings.requested_by === 'required'" placeholder="Nom de la personne">
      <p v-if="errors.requested_by" class="field-error">{{ errors.requested_by[0] }}</p>
    </div>
    <div>
      <p class="label">Pour qui ?</p>
      <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Pour qui">
        <button v-for="k in KINDS" :key="k.value" type="button" role="radio" :aria-checked="kind === k.value" :class="chip(kind === k.value)" @click="kind = k.value">{{ k.label }}</button>
      </div>
      <p v-if="kind === 'hq'" class="mt-1 text-xs text-slate-600">Remis au siège, à l'adresse et au contact du client.</p>
      <div v-if="kind === 'department'" class="mt-2">
        <label class="label" for="dep-to">Département destinataire *</label>
        <select id="dep-to" v-model="form.to_department_id" class="input" required>
          <option :value="null" disabled>Choisir…</option>
          <option v-for="d in targets" :key="d.id" :value="d.id">{{ d.label }}</option>
        </select>
        <p v-if="target" class="mt-1 text-xs text-slate-600">
          Remis à {{ target.manager_name || 'son responsable' }}<template v-if="target.location"> · {{ target.location }}</template><template v-if="target.own_address"> · {{ target.pickup_zone_name }}</template>
        </p>
      </div>
      <p v-if="errors.to_department_id" class="field-error">{{ errors.to_department_id[0] }}</p>
    </div>
  </section>
</template>

<script setup>
import Icone from '../ui/Icone.vue'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  form: { type: Object, required: true },
  all: { type: Array, required: true },
  senders: { type: Array, required: true },
  settings: { type: Object, required: true },
  scope: { type: Array, default: null },
  errors: { type: Object, default: () => ({}) },
})
// Pour qui : 'hq' (le siège), 'department' ou 'person' (destinataire et annuaire)
const kind = defineModel('kind', { type: String, default: 'person' })

const sender = computed(() => props.all.find((d) => d.id === props.form.department_id))
const target = computed(() => props.all.find((d) => d.id === props.form.to_department_id))
const targets = computed(() => props.all.filter((d) => d.id !== props.form.department_id))
const chip = (on) => ['rounded-full px-3 py-1 text-sm ring-1', on ? 'bg-slate-900 text-white ring-slate-900' : 'bg-white ring-slate-300']
const quotaText = (d) => (d.usage?.quota ? ` · ${d.usage.used}/${d.usage.quota} ce mois` : '')
const KINDS = [
  { value: 'hq', label: 'Le siège' },
  { value: 'department', label: 'Un département' },
  { value: 'person', label: 'Une autre personne' },
]

watch(kind, (k) => {
  Object.assign(props.form, { to_headquarters: k === 'hq' ? true : null, to_department_id: k === 'department' ? props.form.to_department_id : null })
})

// Départ : le siège (possible pour tous, employés compris) ou un département. On ne part pas de là où l'on va :
// vers le siège, d'un département
const senderRequired = computed(() => !!props.settings.required || !!props.scope)
const startKind = ref(props.form.department_id ? 'department' : (props.form.from_headquarters ? 'hq' : null))
watch(startKind, (k) => {
  props.form.from_headquarters = k === 'hq' ? true : null
  if (k !== 'department') props.form.department_id = null
  else if (!props.form.department_id && props.senders.length === 1) props.form.department_id = props.senders[0].id
})
// Départ proposé d'office : le seul département possible (obligatoire ou employé rattaché), sinon le siège quand
// le départ n'est pas obligatoire
watch(() => props.senders, (list) => {
  if (props.form.department_id && !list.some((d) => d.id === props.form.department_id)) props.form.department_id = null
  if (startKind.value === 'department' && !props.form.department_id && !list.length) startKind.value = null
  if (startKind.value) return
  if (list.length === 1 && senderRequired.value) startKind.value = 'department'
  else if (!senderRequired.value) startKind.value = 'hq'
}, { immediate: true })
watch(() => props.form.to_headquarters, (hq) => { if (hq && startKind.value === 'hq') startKind.value = props.senders.length ? 'department' : null })
</script>
