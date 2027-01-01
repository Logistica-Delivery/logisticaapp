<template>
  <!-- Double authentification de la personne connectée : activation par QR code, codes de secours -->
  <section class="space-y-3">
    <div class="flex items-start justify-between gap-3">
      <div>
        <p class="flex items-center gap-1.5 font-medium">
          <Icone nom="securite" />Double authentification
          <span v-if="state?.enabled" class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Activée</span>
          <span v-else-if="state?.required" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Obligatoire</span>
        </p>
        <p class="text-sm text-slate-600">
          <template v-if="state?.enabled">
            Un code de votre application d'authentification est demandé à chaque connexion.
            Codes de secours restants : <strong>{{ state.recovery_codes_left }}</strong>.
          </template>
          <template v-else-if="state?.required">
            Votre rôle l'impose : activez-la pour accéder à l'application. Il vous faut une application
            d'authentification sur votre téléphone (Google Authenticator, Microsoft Authenticator…).
          </template>
          <template v-else>
            En plus du mot de passe, un code à 6 chiffres de votre téléphone est demandé à la connexion.
          </template>
        </p>
      </div>
      <button v-if="state && !state.enabled && step === null" type="button" class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-50" @click="step = 'password'">
        Activer
      </button>
    </div>

    <p v-if="error" class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-3 py-2" role="alert">{{ error }}</p>

    <!-- Activation 1 : mot de passe -->
    <form v-if="step === 'password'" class="space-y-3" @submit.prevent="start">
      <label v-if="hasPassword" class="block">
        <span class="text-sm font-medium text-slate-700">Votre mot de passe</span>
        <input v-model="password" type="password" autocomplete="current-password" required :class="inputClass">
      </label>
      <div class="flex gap-2">
        <button type="submit" :disabled="busy" :class="primary">{{ busy ? 'Préparation…' : 'Continuer' }}</button>
        <button type="button" class="rounded-xl border border-slate-300 px-4 py-2.5 font-medium" @click="reset">Annuler</button>
      </div>
    </form>

    <!-- Activation 2 : QR code, puis premier code -->
    <form v-else-if="step === 'scan'" class="space-y-3" @submit.prevent="confirm">
      <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-700">
        <li>Dans votre application d'authentification, ajoutez un compte et scannez ce QR code.</li>
        <li>Tapez le code à 6 chiffres qu'elle affiche.</li>
      </ol>
      <div class="flex flex-col items-center gap-2 rounded-xl bg-slate-50 p-4">
        <img v-if="qr" :src="qr" alt="QR code à scanner avec l'application d'authentification" class="h-48 w-48">
        <p class="text-xs text-slate-600">Impossible de scanner ? Saisissez cette clé :</p>
        <p class="select-all font-mono text-sm font-semibold tracking-wider text-slate-800">{{ setup.secret }}</p>
      </div>
      <label class="block">
        <span class="text-sm font-medium text-slate-700">Code de vérification</span>
        <input v-model.trim="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456" required :class="[inputClass, 'text-center text-xl tracking-widest']">
      </label>
      <div class="flex gap-2">
        <button type="submit" :disabled="busy" :class="primary">{{ busy ? 'Vérification…' : 'Activer' }}</button>
        <button type="button" class="rounded-xl border border-slate-300 px-4 py-2.5 font-medium" @click="reset">Annuler</button>
      </div>
    </form>

    <!-- Codes de secours : montrés une seule fois -->
    <div v-else-if="step === 'codes'" class="space-y-3">
      <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-sm text-amber-900">
        Gardez ces 10 codes de secours en lieu sûr (imprimés, dans le coffre de la direction). Chacun permet
        de se connecter une fois si votre téléphone est perdu. Ils ne seront plus affichés.
      </div>
      <ul class="grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-4 font-mono text-sm">
        <li v-for="c in recoveryCodes" :key="c" class="text-center">{{ c }}</li>
      </ul>
      <div class="flex flex-wrap gap-2">
        <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 font-medium" @click="copyCodes"><Icone nom="copier" />Copier</button>
        <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 font-medium" @click="printCodes"><Icone nom="imprimer" />Imprimer</button>
        <button type="button" :class="primary" @click="done">C'est noté</button>
      </div>
    </div>

    <!-- Activée : nouveaux codes de secours, désactivation (si le rôle ne l'impose pas) -->
    <form v-else-if="step === 'manage'" class="space-y-3" @submit.prevent="runManage">
      <p class="text-sm text-slate-700">
        {{ manageAction === 'codes'
          ? 'Les anciens codes de secours ne fonctionneront plus.'
          : 'Votre compte ne sera plus protégé que par le mot de passe.' }}
        Confirmez avec un code de votre application.
      </p>
      <label class="block">
        <span class="text-sm font-medium text-slate-700">Code de vérification</span>
        <input v-model.trim="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="11" placeholder="123456" required :class="[inputClass, 'text-center text-xl tracking-widest']">
      </label>
      <div class="flex gap-2">
        <button type="submit" :disabled="busy" :class="manageAction === 'disable' ? danger : primary">
          {{ manageAction === 'codes' ? 'Nouveaux codes' : 'Désactiver' }}
        </button>
        <button type="button" class="rounded-xl border border-slate-300 px-4 py-2.5 font-medium" @click="reset">Annuler</button>
      </div>
    </form>

    <div v-else-if="state?.enabled" class="flex flex-wrap gap-2">
      <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-50" @click="manage('codes')">Nouveaux codes de secours</button>
      <button v-if="!state.required" type="button" class="rounded-lg border border-red-200 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50" @click="manage('disable')">Désactiver</button>
    </div>
  </section>
</template>

<script setup>
import QRCode from 'qrcode'
import { computed, onMounted, ref } from 'vue'
import Icone from './ui/Icone.vue'
import http, { apiErrorMessage } from '../bootstrap/axios'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toasts'

// Page d'activation obligatoire : le formulaire s'ouvre tout de suite
const props = defineProps({ autostart: { type: Boolean, default: false } })
const emit = defineEmits(['enabled'])

const inputClass = 'mt-1 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[var(--app-color,#0f172a)] focus:border-transparent'
const primary = 'flex-1 rounded-xl bg-[var(--app-color,#0f172a)] px-4 py-2.5 font-semibold text-white disabled:opacity-60'
const danger = 'flex-1 rounded-xl bg-red-600 px-4 py-2.5 font-semibold text-white disabled:opacity-60'

const auth = useAuthStore()
const toasts = useToastStore()
const hasPassword = computed(() => auth.user?.has_password !== false)

const state = ref(null)
// null, password, scan, codes, manage
const step = ref(null)
const manageAction = ref(null)
const password = ref('')
const code = ref('')
const setup = ref(null)
const qr = ref('')
const recoveryCodes = ref([])
const busy = ref(false)
const error = ref('')

async function load() {
  try {
    const { data } = await http.get('/auth/two-factor')
    state.value = data.data
    if (props.autostart && !data.data.enabled && step.value === null) step.value = 'password'
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
}

async function run(fn) {
  busy.value = true
  error.value = ''
  try {
    await fn()
  } catch (e) {
    error.value = apiErrorMessage(e)
    code.value = ''
  } finally {
    busy.value = false
  }
}

const start = () => run(async () => {
  const { data } = await http.post('/auth/two-factor/setup', { password: password.value })
  setup.value = data.data
  qr.value = await QRCode.toDataURL(data.data.uri, { width: 384, margin: 1 })
  password.value = ''
  step.value = 'scan'
})

const confirm = () => run(async () => {
  const { data } = await http.post('/auth/two-factor/confirm', { code: code.value })
  recoveryCodes.value = data.data.recovery_codes
  setup.value = null
  qr.value = ''
  code.value = ''
  step.value = 'codes'
  if (auth.user) auth.user = { ...auth.user, two_factor_enabled: true }
  await load()
})

function manage(action) {
  manageAction.value = action
  code.value = ''
  error.value = ''
  step.value = 'manage'
}

const runManage = () => run(async () => {
  if (manageAction.value === 'codes') {
    const { data } = await http.post('/auth/two-factor/recovery-codes', { code: code.value })
    recoveryCodes.value = data.data.recovery_codes
    code.value = ''
    step.value = 'codes'
  } else {
    await http.delete('/auth/two-factor', { data: { code: code.value } })
    if (auth.user) auth.user = { ...auth.user, two_factor_enabled: false }
    toasts.success('Double authentification désactivée.')
    reset()
  }
  await load()
})

async function copyCodes() {
  try {
    await navigator.clipboard.writeText(recoveryCodes.value.join('\n'))
    toasts.success('Codes copiés.')
  } catch {
    toasts.error('Copie impossible : notez-les à la main.')
  }
}

function printCodes() {
  const win = window.open('', '_blank', 'width=480,height=640')
  if (!win) return
  const who = [auth.user?.name, auth.user?.email || auth.user?.phone].filter(Boolean).join(' · ')
  win.document.title = 'Codes de secours'
  const body = win.document.body
  body.style.fontFamily = 'sans-serif'
  const h = win.document.createElement('h2')
  h.textContent = 'Codes de secours — double authentification'
  const p = win.document.createElement('p')
  p.textContent = `${who} · ${new Date().toLocaleDateString('fr-FR')} · chaque code ne sert qu'une fois`
  const ul = win.document.createElement('ul')
  ul.style.fontFamily = 'monospace'
  ul.style.fontSize = '16px'
  for (const c of recoveryCodes.value) {
    const li = win.document.createElement('li')
    li.textContent = c
    ul.appendChild(li)
  }
  body.append(h, p, ul)
  win.print()
}

function done() {
  const wasEnabling = !!recoveryCodes.value.length && state.value?.enabled
  recoveryCodes.value = []
  reset()
  if (wasEnabling) emit('enabled')
}

function reset() {
  step.value = null
  manageAction.value = null
  password.value = ''
  code.value = ''
  setup.value = null
  qr.value = ''
  error.value = ''
}

onMounted(load)
</script>
