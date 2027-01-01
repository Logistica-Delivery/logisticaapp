<template>
  <!-- Double authentification : mot de passe accepté, code de l'application demandé -->
  <form v-if="auth.twoFactorChallenge" class="space-y-4" :style="{ '--app-color': color }" @submit.prevent="submitCode">
    <div class="space-y-1">
      <p class="flex items-center gap-1.5 font-semibold text-slate-800"><Icone nom="securite" />Vérification en deux étapes</p>
      <p class="text-sm text-slate-600">
        {{ useRecovery
          ? 'Tapez l\'un de vos codes de secours (il ne servira plus ensuite).'
          : 'Ouvrez votre application d\'authentification et tapez le code à 6 chiffres affiché pour ce compte.' }}
      </p>
    </div>

    <p v-if="error" class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-3 py-2" role="alert">{{ error }}</p>

    <label class="block">
      <span class="text-sm font-medium text-slate-700">{{ useRecovery ? 'Code de secours' : 'Code de vérification' }}</span>
      <input
        ref="codeInput"
        v-model.trim="code"
        type="text"
        :inputmode="useRecovery ? 'text' : 'numeric'"
        :autocomplete="useRecovery ? 'off' : 'one-time-code'"
        :maxlength="useRecovery ? 11 : 6"
        :placeholder="useRecovery ? 'abcde-12345' : '123456'"
        required
        :class="['mt-1 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-center text-xl tracking-widest focus:outline-none focus:ring-2 focus:border-transparent', ring]"
      >
    </label>

    <button type="submit" :disabled="loading" :class="['w-full rounded-xl py-3.5 text-base font-bold text-white shadow-sm disabled:opacity-60 transition', button]">
      {{ loading ? 'Vérification…' : 'Valider' }}
    </button>

    <div class="flex items-center justify-between text-sm">
      <button type="button" class="text-slate-600 hover:underline" @click="toggleRecovery">
        {{ useRecovery ? 'Utiliser l\'application' : 'Téléphone perdu ? Code de secours' }}
      </button>
      <button type="button" class="text-slate-600 hover:underline" @click="cancelCode">Annuler</button>
    </div>
  </form>

  <form v-else class="space-y-4" :style="{ '--app-color': color }" @submit.prevent="submit">
    <div v-if="error" class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-3 py-2 space-y-2" role="alert">
      <p>{{ error }}</p>
      <!-- Compte d'un autre espace : lien vers sa page de connexion (sauf dans une application limitée à un espace) -->
      <RouterLink v-if="otherSpace" :to="otherSpace.to" class="inline-block rounded-lg bg-white px-3 py-1.5 font-semibold text-red-800 ring-1 ring-red-200">
        {{ otherSpace.label }} →
      </RouterLink>
    </div>

    <label class="block">
      <span class="text-sm font-medium text-slate-700">Téléphone ou e-mail</span>
      <input
        v-model.trim="login"
        type="text"
        autocomplete="username"
        inputmode="email"
        placeholder="07 00 00 00 00"
        required
        :class="['mt-1 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base focus:outline-none focus:ring-2 focus:border-transparent', ring]"
      >
    </label>

    <label class="block">
      <span class="text-sm font-medium text-slate-700">Mot de passe</span>
      <span class="relative mt-1 block">
        <input
          v-model="password"
          :type="showPassword ? 'text' : 'password'"
          autocomplete="current-password"
          required
          :class="['w-full rounded-xl border border-slate-300 bg-white px-4 py-3 pr-12 text-base focus:outline-none focus:ring-2 focus:border-transparent', ring]"
        >
        <button type="button" class="absolute inset-y-0 right-0 px-3 text-slate-600" :aria-label="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'" @click="showPassword = !showPassword">
          <StatusIcon :name="showPassword ? 'eye-off' : 'eye'" class="h-5 w-5" />
        </button>
      </span>
    </label>

    <p class="text-right -mt-2">
      <RouterLink :to="{ path: '/mot-de-passe-oublie', query: { espace: tone } }" class="text-sm text-slate-600 hover:underline">Mot de passe oublié ?</RouterLink>
    </p>

    <button type="submit" :disabled="loading" :class="['w-full rounded-xl py-3.5 text-base font-bold text-white shadow-sm disabled:opacity-60 transition', button]">
      {{ loading ? 'Connexion…' : 'Se connecter' }}
    </button>
  </form>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import StatusIcon from '../mobile/StatusIcon.vue'
import Icone from '../ui/Icone.vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { apiErrorMessage } from '../../bootstrap/axios'
import { LOGIN_PAGES, SPACE_FROM_SERVER } from '../../bootstrap/session'
import { appLock } from '../../native'
import { spaceColor } from '../../composables/useBranding'

const props = defineProps({
  // merchant (vert), staff (ardoise), courier (bleu), mechanic (orange)
  tone: { type: String, default: 'merchant' },
})

// Couleur de l'espace choisie par l'entreprise (Paramètres › Apparence)
const TONE_SPACES = { merchant: 'marchand', staff: 'admin', courier: 'livreur', mechanic: 'mecanicien' }
const color = computed(() => spaceColor(TONE_SPACES[props.tone]))
const ring = 'focus:ring-[var(--app-color)]'
const button = 'bg-[var(--app-color)] hover:brightness-110'

const login = ref('')
const password = ref('')
const showPassword = ref(false)
const error = ref('')
const otherSpace = ref(null)
const loading = ref(false)
const SPACE_LABELS = { marchand: 'Aller à l\'espace client', livreur: 'Aller à l\'espace livreur', mecanicien: 'Aller à l\'espace mécanicien', admin: 'Aller à l\'espace équipe' }

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const code = ref('')
const useRecovery = ref(false)
const codeInput = ref(null)

function goHome() {
  // Chacun arrive dans son espace, quelle que soit la page de connexion utilisée
  const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith(auth.homeRoute) ? route.query.redirect : null
  router.replace(redirect || auth.homeRoute)
}

async function submit() {
  error.value = ''
  otherSpace.value = null
  loading.value = true
  try {
    await auth.login({ login: login.value, password: password.value })
    if (auth.twoFactorChallenge) {
      password.value = ''
      await nextTick()
      codeInput.value?.focus()
      return
    }
    goHome()
  } catch (e) {
    error.value = apiErrorMessage(e, 'Connexion impossible. Vérifiez votre réseau.')
    const space = SPACE_FROM_SERVER[e.response?.data?.space]
    if (space && !appLock()) otherSpace.value = { to: LOGIN_PAGES[space], label: SPACE_LABELS[space] }
  } finally {
    loading.value = false
  }
}

async function submitCode() {
  error.value = ''
  loading.value = true
  try {
    await auth.verifyTwoFactor(code.value)
    goHome()
  } catch (e) {
    error.value = apiErrorMessage(e, 'Vérification impossible. Vérifiez votre réseau.')
    code.value = ''
  } finally {
    loading.value = false
  }
}

function toggleRecovery() {
  useRecovery.value = !useRecovery.value
  code.value = ''
  error.value = ''
  codeInput.value?.focus()
}

function cancelCode() {
  auth.cancelTwoFactor()
  code.value = ''
  error.value = ''
  useRecovery.value = false
}
</script>
