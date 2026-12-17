<template>
  <div class="space-y-4" :style="accentStyle">
    <!-- En-tête : à quoi sert l'écran, combien de comptes, et l'action principale -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="font-semibold text-slate-900">{{ loaded ? countLabel : 'Comptes' }}</p>
        <p class="text-sm text-slate-600">Qui se connecte à l'espace du client, et ce que chacun peut faire.</p>
      </div>
      <button v-if="assignable.length" type="button" :class="primaryBtn" @click="open()">
        <Icone nom="nouveau-compte" taille="petite" />Ajouter un compte
      </button>
    </div>

    <p v-if="error" class="field-error">{{ error }}</p>

    <!-- Liste des comptes -->
    <ul class="@container divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200 bg-white">
      <li v-if="!loaded" class="p-4 text-sm text-slate-600">Chargement…</li>
      <li v-for="u in accounts" :key="u.id" class="flex items-center gap-3 p-4 @xl:gap-4">
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full text-sm font-bold" :class="u.status === 'active' ? 'bg-[color-mix(in_srgb,var(--accent)_12%,white)] text-[color-mix(in_srgb,var(--accent)_85%,black)]' : 'bg-slate-100 text-slate-500'" aria-hidden="true">{{ initials(u.name) }}</span>
        <!-- Téléphone : nom, contact et rôle les uns sous les autres ; ordinateur : en colonnes alignées -->
        <div class="min-w-0 flex-1 @xl:flex @xl:items-center @xl:gap-4">
          <div class="min-w-0 @xl:flex-1">
            <p class="truncate font-semibold text-slate-900">
              {{ u.name }}
              <span v-if="u.id === auth.user?.id" class="ml-1 text-xs font-medium text-slate-500">(vous)</span>
              <span v-if="u.status !== 'active'" class="ml-1.5 rounded-full bg-red-50 px-2 py-0.5 align-middle text-xs font-semibold text-red-700">Suspendu</span>
            </p>
            <p class="truncate text-sm text-slate-600">{{ localPhone(u.phone) }}<template v-if="u.email"> · {{ u.email }}</template></p>
          </div>
          <div class="mt-1.5 flex flex-wrap gap-1.5 @xl:mt-0 @xl:w-48 @xl:shrink-0 @xl:justify-end">
            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="ROLE_BADGES[u.role] || 'bg-slate-100 text-slate-700'">{{ u.role_label }}</span>
          </div>
          <p class="hidden shrink-0 text-right text-xs text-slate-500 @3xl:block @3xl:w-32">{{ u.last_login_at ? `Vu le ${dateTime(u.last_login_at)}` : 'Jamais connecté' }}</p>
        </div>
        <div class="flex shrink-0 justify-end @xl:w-28">
          <button v-if="canEdit(u)" type="button" class="btn-secondary min-h-9 px-2.5 py-1.5 @xl:px-3" :aria-label="`Modifier le compte de ${u.name}`" @click="open(u)">
            <Icone nom="modifier" taille="petite" /><span class="hidden @xl:inline">Modifier</span>
          </button>
        </div>
      </li>
      <li v-if="loaded && !accounts.length" class="p-4 text-sm text-slate-600">Aucun compte.</li>
    </ul>

    <!-- Sans droit de création, les rôles ne sont pas montrés dans le formulaire : on les garde ici -->
    <details v-if="!assignable.length && roles.length" class="text-sm">
      <summary class="cursor-pointer text-slate-600">Les rôles</summary>
      <ul class="mt-2 space-y-1">
        <li v-for="r in roles" :key="r.value"><b>{{ r.label }}</b> : {{ r.description }}</li>
      </ul>
    </details>

    <Modal :open="form.open" :title="modalTitle" wide @close="close">
      <!-- Compte créé : les identifiants à transmettre -->
      <div v-if="created" class="space-y-4" :style="accentStyle">
        <div class="flex items-start gap-3 rounded-xl bg-emerald-50 p-4 text-emerald-900">
          <Icone nom="valider" />
          <div>
            <p class="font-semibold">Le compte de {{ created.name }} est prêt.</p>
            <p class="text-sm">Transmettez-lui ses identifiants. Le mot de passe ne sera plus affiché après cette fenêtre.</p>
          </div>
        </div>
        <dl class="grid gap-3 rounded-xl border border-slate-200 p-4 text-sm sm:grid-cols-3">
          <div><dt class="text-slate-500">Adresse</dt><dd class="font-medium break-all">{{ appUrl }}</dd></div>
          <div><dt class="text-slate-500">Téléphone</dt><dd class="font-medium">{{ localPhone(created.phone) }}</dd></div>
          <div><dt class="text-slate-500">Mot de passe</dt><dd class="font-mono font-medium">{{ created.password }}</dd></div>
        </dl>
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button type="button" class="btn-secondary" @click="close">Terminé</button>
          <button type="button" class="btn-secondary" @click="copyCredentials"><Icone nom="copier" taille="petite" />Copier</button>
          <a :href="whatsappCredentials" target="_blank" rel="noopener" :class="primaryBtn"><Icone nom="whatsapp" taille="petite" />Envoyer par WhatsApp</a>
        </div>
      </div>

      <form v-else class="space-y-6" :style="accentStyle" novalidate @submit.prevent="save">
        <p v-if="form.error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-critique" role="alert">{{ form.error }}</p>

        <!-- 1. La personne -->
        <fieldset>
          <legend class="mb-3 flex items-center gap-2 font-semibold text-slate-900"><span :class="stepNum">1</span>La personne</legend>
          <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
            <div class="sm:col-span-2">
              <label class="label" for="ma-name">Nom et prénom</label>
              <input id="ma-name" ref="nameInput" v-model.trim="form.name" class="input aria-[invalid=true]:border-critique" required maxlength="255" autocomplete="off" placeholder="Ex. : Awa Traoré" :aria-invalid="!!fieldError('name')">
              <p v-if="fieldError('name')" class="field-error">{{ fieldError('name') }}</p>
            </div>
            <div>
              <label class="label" for="ma-phone">Téléphone</label>
              <input v-if="!form.id" id="ma-phone" v-model.trim="form.phone" class="input aria-[invalid=true]:border-critique" required inputmode="tel" autocomplete="off" placeholder="07 00 00 00 00" :aria-invalid="!!fieldError('phone')">
              <p v-else id="ma-phone" class="input flex items-center bg-slate-50 text-slate-600">{{ localPhone(form.phone) }}</p>
              <p v-if="fieldError('phone')" class="field-error">{{ fieldError('phone') }}</p>
              <p v-else class="mt-1 text-xs text-slate-500">{{ form.id ? 'C\'est son identifiant : il ne se change pas.' : 'Il s\'en sert pour se connecter.' }}</p>
            </div>
            <div>
              <label class="label" for="ma-email">E-mail <span class="font-normal text-slate-500">(facultatif)</span></label>
              <input id="ma-email" v-model.trim="form.email" type="email" class="input aria-[invalid=true]:border-critique" autocomplete="off" placeholder="awa@exemple.com" :aria-invalid="!!fieldError('email')">
              <p v-if="fieldError('email')" class="field-error">{{ fieldError('email') }}</p>
            </div>
          </div>
        </fieldset>

        <!-- 2. Le rôle : chaque choix montre ce qu'il permet -->
        <fieldset>
          <legend class="mb-3 flex items-center gap-2 font-semibold text-slate-900"><span :class="stepNum">2</span>Ce qu'il peut faire</legend>
          <div class="grid gap-2 sm:grid-cols-2">
            <label
              v-for="r in assignableRoles"
              :key="r.value"
              class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition focus-within:ring-2 focus-within:ring-[color-mix(in_srgb,var(--accent)_35%,transparent)]"
              :class="form.role === r.value ? 'border-[var(--accent)] bg-[color-mix(in_srgb,var(--accent)_7%,white)]' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'"
            >
              <input v-model="form.role" type="radio" name="ma-role" :value="r.value" class="mt-0.5 h-4 w-4 shrink-0 accent-[var(--accent)]">
              <span class="min-w-0">
                <span class="block text-sm font-semibold text-slate-900">{{ r.label }}</span>
                <span class="block text-xs text-slate-600">{{ r.description }}</span>
              </span>
            </label>
          </div>
          <p v-if="fieldError('role')" class="field-error">{{ fieldError('role') }}</p>
        </fieldset>

        <!-- 3. Connexion -->
        <fieldset>
          <legend class="mb-3 flex items-center gap-2 font-semibold text-slate-900"><span :class="stepNum">3</span>Connexion</legend>
          <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
            <div v-if="form.id">
              <span class="label">Accès</span>
              <div class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1" role="radiogroup" aria-label="Accès">
                <button v-for="s in STATUSES" :key="s.value" type="button" role="radio" :aria-checked="form.status === s.value" class="min-h-8 rounded-md text-sm font-semibold transition" :class="form.status === s.value ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'" @click="form.status = s.value">{{ s.label }}</button>
              </div>
              <p class="mt-1 text-xs text-slate-500">{{ form.status === 'suspended' ? 'Déconnecté de tous ses appareils, il ne peut plus entrer.' : 'Il peut se connecter.' }}</p>
            </div>
            <div :class="form.id ? '' : 'sm:col-span-2'">
              <label class="label" for="ma-password">{{ form.id ? 'Nouveau mot de passe' : 'Mot de passe' }} <span v-if="form.id" class="font-normal text-slate-500">(facultatif)</span></label>
              <div class="flex gap-2">
                <div class="relative min-w-0 flex-1">
                  <input id="ma-password" v-model="form.password" :type="form.showPassword ? 'text' : 'password'" class="input pr-10 aria-[invalid=true]:border-critique" :class="form.password ? 'font-mono' : ''" :required="!form.id" minlength="8" autocomplete="new-password" :placeholder="form.id ? 'Laisser vide pour le garder' : '8 caractères au moins'" :aria-invalid="!!fieldError('password')">
                  <button type="button" class="absolute inset-y-0 right-0 grid w-10 place-items-center text-slate-500 hover:text-slate-800" :aria-label="form.showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'" @click="form.showPassword = !form.showPassword">
                    <Icone :nom="form.showPassword ? 'masquer' : 'voir'" taille="petite" />
                  </button>
                </div>
                <button type="button" class="btn-secondary shrink-0" @click="generatePassword"><Icone nom="actualiser" taille="petite" />Générer</button>
              </div>
              <p v-if="fieldError('password')" class="field-error">{{ fieldError('password') }}</p>
              <p v-else class="mt-1 text-xs text-slate-500">{{ form.id ? 'Le changer le déconnecte de tous ses appareils.' : 'Vous pourrez le lui envoyer à l\'étape suivante.' }}</p>
            </div>
          </div>
        </fieldset>

        <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
          <button type="button" class="btn-secondary" @click="close">Annuler</button>
          <button type="submit" :class="[primaryBtn, 'sm:min-w-44']" :disabled="form.saving">
            {{ form.saving ? 'Enregistrement…' : (form.id ? 'Enregistrer' : 'Créer le compte') }}
          </button>
        </div>
      </form>
    </Modal>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import Modal from '../Modal.vue'
import Icone from '../ui/Icone.vue'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { dateTime, localPhone } from '../../utils/format'

/**
 * Comptes d'un client (propriétaire, gestionnaire, agent, lecteur) : par l'équipe ou par le client lui-même.
 * « client » : affiché dans l'espace client (couleur de l'entreprise) plutôt que dans l'administration.
 */
const props = defineProps({
  merchantId: { type: Number, required: true },
  client: { type: Boolean, default: false },
})
const auth = useAuthStore()
const toasts = useToastStore()
const accounts = ref([])
const roles = ref([])
const assignable = ref([])
const loaded = ref(false)
const error = ref('')
const created = ref(null)
const nameInput = ref(null)

const ROLE_BADGES = {
  merchant_owner: 'bg-violet-50 text-violet-700',
  merchant_manager: 'bg-blue-50 text-blue-700',
  merchant_staff: 'bg-emerald-50 text-emerald-700',
  merchant_viewer: 'bg-slate-100 text-slate-700',
}
const STATUSES = [{ value: 'active', label: 'Actif' }, { value: 'suspended', label: 'Suspendu' }]

// Couleur d'accent : celle de l'entreprise dans l'espace client, celle de l'équipe dans l'administration
const accentStyle = computed(() => ({ '--accent': props.client ? 'var(--app-color, #0f172a)' : 'var(--admin-color, #0f172a)' }))
const primaryBtn = computed(() => (props.client ? 'btn bg-brand-grad text-white hover:brightness-110' : 'btn-primary'))
const stepNum = 'grid h-6 w-6 shrink-0 place-items-center rounded-full bg-[var(--accent)] text-xs font-bold text-white'

const assignableRoles = computed(() => roles.value.filter((r) => assignable.value.includes(r.value)))
const countLabel = computed(() => `${accounts.value.length} compte${accounts.value.length > 1 ? 's' : ''}`)
const appUrl = window.location.origin

const blank = () => ({
  open: false, id: null, originalName: '', name: '', phone: '', email: '', role: 'merchant_staff', status: 'active',
  password: '', showPassword: false, error: '', errors: {}, saving: false,
})
const form = reactive(blank())
const modalTitle = computed(() => (created.value ? 'Compte créé' : form.id ? `Modifier le compte de ${form.originalName}` : 'Nouveau compte'))

// Un champ corrigé perd son message d'erreur
for (const key of ['name', 'phone', 'email', 'role', 'password']) {
  watch(() => form[key], () => { if (form.errors[key]) form.errors = { ...form.errors, [key]: undefined } })
}

const initials = (name) => (name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('')
const canEdit = (u) => assignable.value.includes(u.role) && u.id !== auth.user?.id
const fieldError = (key) => form.errors[key]?.[0] ?? ''

async function load() {
  try {
    const { data } = await http.get(`/merchants/${props.merchantId}/users`)
    accounts.value = data.data
    roles.value = data.roles
    assignable.value = data.assignable
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    loaded.value = true
  }
}

function open(u = null) {
  created.value = null
  Object.assign(form, blank(), {
    open: true,
    id: u?.id ?? null,
    originalName: u?.name ?? '',
    name: u?.name ?? '',
    phone: u?.phone ?? '',
    email: u?.email ?? '',
    role: u?.role ?? (assignable.value.includes('merchant_staff') ? 'merchant_staff' : assignable.value[0]),
    status: u?.status ?? 'active',
  })
  nextTick(() => nameInput.value?.focus())
}

function close() {
  form.open = false
  created.value = null
}

// Mot de passe facile à dicter : ni 0/O ni 1/l/I
function generatePassword() {
  const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  const values = crypto.getRandomValues(new Uint32Array(10))
  form.password = Array.from(values, (v) => chars[v % chars.length]).join('')
  form.showPassword = true
}

function validate() {
  const errors = {}
  if (!form.name) errors.name = ['Indiquez le nom.']
  if (!form.id && !form.phone) errors.phone = ['Indiquez le téléphone.']
  if (form.email && !/^\S+@\S+\.\S+$/.test(form.email)) errors.email = ['Cette adresse e-mail n\'est pas valide.']
  if (!form.role) errors.role = ['Choisissez un rôle.']
  if (!form.id && !form.password) errors.password = ['Choisissez un mot de passe, ou touchez « Générer ».']
  else if (form.password && form.password.length < 8) errors.password = ['8 caractères au moins.']
  form.errors = errors
  return !Object.keys(errors).length
}

async function save() {
  if (!validate()) return
  form.saving = true
  form.error = ''
  try {
    if (form.id) {
      await http.patch(`/merchants/${props.merchantId}/users/${form.id}`, {
        name: form.name, email: form.email || null, role: form.role, status: form.status, password: form.password || undefined,
      })
      form.open = false
      toasts.success('Compte enregistré.')
    } else {
      const { data } = await http.post(`/merchants/${props.merchantId}/users`, {
        name: form.name, phone: form.phone, email: form.email || null, role: form.role, password: form.password,
      })
      created.value = { name: data.data.name, phone: data.data.phone, password: form.password }
    }
    load()
  } catch (e) {
    form.errors = e.response?.data?.errors ?? {}
    form.error = Object.keys(form.errors).length ? 'Vérifiez les champs signalés.' : apiErrorMessage(e)
  } finally {
    form.saving = false
  }
}

const credentialsText = computed(() => (created.value
  ? `Bonjour ${created.value.name}, votre compte est prêt.\nAdresse : ${appUrl}\nTéléphone : ${localPhone(created.value.phone)}\nMot de passe : ${created.value.password}`
  : ''))
const whatsappCredentials = computed(() => (created.value
  ? `https://wa.me/${created.value.phone.replace(/\D/g, '')}?text=${encodeURIComponent(credentialsText.value)}`
  : '#'))

async function copyCredentials() {
  try {
    await navigator.clipboard.writeText(credentialsText.value)
    toasts.success('Identifiants copiés.')
  } catch {
    toasts.error('Copie impossible : notez-les à la main.')
  }
}

onMounted(load)
</script>
