<template>
  <section class="card p-4 space-y-3">
    <h2 class="font-semibold">Secteurs d'activité</h2>
    <p class="text-sm text-slate-600">Proposés dans la liste déroulante de chaque fiche. Renommer un secteur met à jour toutes ses fiches.</p>
    <p v-if="!loaded" class="text-sm text-slate-500">Chargement…</p>
    <template v-else>
      <ul v-if="sectors.length" class="divide-y text-sm">
        <li v-for="x in sectors" :key="x.name" class="flex flex-wrap items-center justify-between gap-2 py-1.5">
          <span>{{ x.name }} <span class="text-slate-500">· {{ fiches(x.count) }}</span></span>
          <span class="flex gap-3 text-xs">
            <button type="button" class="text-blue-700" @click="rename(x)">Renommer</button>
            <button type="button" class="text-red-600" @click="remove(x)">Retirer</button>
          </span>
        </li>
      </ul>
      <p v-else class="text-sm text-slate-600">Aucun secteur : ajoutez-en un.</p>
      <form class="flex gap-2" @submit.prevent="add">
        <input v-model.trim="name" class="input flex-1" maxlength="120" placeholder="Nouveau secteur" aria-label="Nouveau secteur">
        <button class="btn-secondary" :disabled="!name || busy">Ajouter</button>
      </form>

      <!-- Secteurs saisis à la main auparavant (import de l'ancienne base) : à rattacher à la liste -->
      <div v-if="legacy.length" class="rounded bg-amber-50 p-3 text-sm text-amber-900 space-y-2">
        <p><b>Secteurs saisis à la main auparavant</b> : rattachez-les à un secteur de la liste, leurs fiches suivent.</p>
        <div v-for="x in legacy" :key="x.name" class="grid grid-cols-[1fr_auto] items-center gap-2 sm:grid-cols-[1fr_auto_14rem]">
          <span class="font-mono break-all">{{ x.name }}</span>
          <span class="text-slate-600">{{ fiches(x.count) }}</span>
          <select v-model="targets[x.name]" class="input col-span-2 sm:col-span-1" :aria-label="`Rattacher ${x.name} à`">
            <option value="">— Laisser tel quel —</option>
            <option v-for="s in sectors" :key="s.name" :value="s.name">→ {{ s.name }}</option>
          </select>
        </div>
        <button type="button" class="btn-primary" :disabled="busy || !Object.values(targets).some(Boolean)" @click="attach">Rattacher</button>
      </div>
    </template>
    <p v-if="message" :class="['text-sm', failed ? 'field-error' : 'text-emerald-700']">{{ message }}</p>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { confirmDialog, promptDialog } from '../../composables/useDialog'

const sectors = ref([])
const legacy = ref([])
const targets = ref({})
const name = ref('')
const loaded = ref(false)
const busy = ref(false)
const message = ref('')
const failed = ref(false)

const fiches = (n) => `${n} fiche${n > 1 ? 's' : ''}`

function show(data) {
  sectors.value = data.sectors
  legacy.value = data.legacy
  targets.value = Object.fromEntries(data.legacy.map((x) => [x.name, '']))
  loaded.value = true
}

async function run(request, done = '') {
  busy.value = true
  message.value = ''
  failed.value = false
  try {
    const { data } = await request()
    show(data.data)
    message.value = done
    return true
  } catch (e) {
    message.value = apiErrorMessage(e)
    failed.value = true
    return false
  } finally {
    busy.value = false
  }
}

async function add() {
  if (await run(() => http.post('/destination-sectors', { name: name.value }), 'Secteur ajouté.')) name.value = ''
}

async function rename(x) {
  const to = await promptDialog(`Nouveau nom pour « ${x.name} » (${fiches(x.count)}) :`, x.name)
  if (!to || to.trim() === x.name) return
  run(() => http.post('/destination-sectors/rename', { from: x.name, to: to.trim() }), 'Secteur renommé.')
}

async function remove(x) {
  if (!(await confirmDialog(`Retirer « ${x.name} » de la liste ? ${x.count ? `Ses ${fiches(x.count)} le gardent : il apparaîtra dans les secteurs saisis à la main, à rattacher.` : ''}`))) return
  run(() => http.post('/destination-sectors/remove', { name: x.name }), 'Secteur retiré de la liste.')
}

async function attach() {
  for (const [from, to] of Object.entries(targets.value).filter(([, t]) => t)) {
    if (!(await run(() => http.post('/destination-sectors/rename', { from, to }), 'Secteurs rattachés.'))) return
  }
}

onMounted(() => run(() => http.get('/destination-sectors')))
</script>
