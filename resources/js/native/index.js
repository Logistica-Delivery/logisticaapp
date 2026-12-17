// Applications Android et iOS (Capacitor) : le même code que le site, compilé pour une application.
// « livreur » ou « ecommercant » selon l'application, null dans le navigateur (fixé à la compilation).
export const nativeApp = import.meta.env.VITE_NATIVE_APP || null

// Adresse du site auquel l'application parle (fixée à la compilation)
const SITE_URL = (import.meta.env.VITE_APP_URL || 'https://app.logisticadelivery.com').replace(/\/$/, '')

// Application de préproduction (« Jibiat Livreur (préprod) ») : code d'accès de la préproduction saisi au premier
// lancement, gardé sur le téléphone et envoyé dans chaque appel (pas de cookie possible dans l'application)
export const preprodBuild = !!nativeApp && import.meta.env.VITE_NATIVE_PREPROD === '1'
const PREPROD_KEY = 'preprod-access'
export const PREPROD_HEADER = 'X-Preprod-Access'

export function preprodCode() {
  if (!preprodBuild) return null
  try {
    return localStorage.getItem(PREPROD_KEY) || null
  } catch {
    return null
  }
}

export function setPreprodCode(code) {
  try {
    if (code) localStorage.setItem(PREPROD_KEY, code)
    else localStorage.removeItem(PREPROD_KEY)
  } catch { /* stockage indisponible */ }
}

/** En-tête à joindre aux appels du site (application de préproduction seulement) */
export function preprodHeaders() {
  const code = preprodCode()
  return code ? { [PREPROD_HEADER]: code } : {}
}

// Chaque application ne s'ouvre qu'aux comptes de son espace
const APPS = {
  livreur: {
    roles: ['courier'],
    login: '/livreur/connexion',
    home: '/livreur',
    paths: ['/livreur', '/mot-de-passe-oublie', '/invitation', '/bon-de-retour'],
    other: 'Cette application est réservée aux livreurs. Les clients utilisent l\'application « Jibiat Client ».',
  },
  // Application mécanicien : installée depuis le navigateur seulement (PWA)
  mecanicien: {
    roles: ['mechanic'],
    login: '/mecanicien/connexion',
    home: '/mecanicien',
    paths: ['/mecanicien', '/mot-de-passe-oublie', '/invitation'],
    other: 'Cette application est réservée aux mécaniciens.',
  },
  ecommercant: {
    roles: ['merchant_owner', 'merchant_manager', 'merchant_staff', 'merchant_viewer'],
    login: '/marchand/connexion',
    home: '/marchand',
    // Étiquettes et bons de retour : pages d'impression ouvertes depuis l'espace client
    paths: ['/marchand', '/inscription', '/mot-de-passe-oublie', '/suivi', '/etiquette', '/etiquettes', '/bon-de-retour'],
    other: 'Cette application est réservée aux clients. Les livreurs utilisent l\'application « Jibiat Livreur ».',
  },
}

export const nativeConfig = nativeApp ? APPS[nativeApp] : null

// Application installée depuis le navigateur (PWA) : verrouillée sur l'espace d'où elle a été
// installée, comme les applications Android. Repéré à l'ouverture (adresse de départ du manifeste,
// ou fenêtre d'application sur une page de l'espace) et gardé pour la durée de la fenêtre.
const LOCK_KEY = 'app-lock'
function detectInstalledApp() {
  if (nativeApp || typeof window === 'undefined') return null
  try {
    const saved = sessionStorage.getItem(LOCK_KEY)
    if (saved) return saved
    const standalone = window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true
    const fromManifest = new URLSearchParams(window.location.search).get('app')
    if (!standalone && !fromManifest) return null
    const path = window.location.pathname
    const app = fromManifest === 'livreur' || path.startsWith('/livreur') ? 'livreur'
      : fromManifest === 'mecanicien' || path.startsWith('/mecanicien') ? 'mecanicien'
        : (fromManifest === 'marchand' || path === '/' || path.startsWith('/marchand') ? 'ecommercant' : null)
    if (app) sessionStorage.setItem(LOCK_KEY, app)
    return app
  } catch {
    return null
  }
}
const installedApp = detectInstalledApp()

/** Espace auquel l'application est limitée (Android, ou installée depuis le navigateur) ; null sinon */
export function appLock() {
  return nativeConfig || (installedApp ? APPS[installedApp] : null)
}

/** Adresse du site (application) ou du site ouvert (navigateur) */
export function siteOrigin() {
  return nativeApp ? SITE_URL : window.location.origin
}

/** Lien absolu vers une page ou un fichier du site (« /suivi/… » → « https://…/suivi/… ») */
export function siteUrl(path) {
  if (!path || /^(https?:|data:|blob:)/.test(path)) return path
  return siteOrigin() + (path.startsWith('/') ? path : `/${path}`)
}

/** Chemin autorisé dans cette application (les autres espaces restent sur le site) */
export function allowedInApp(path) {
  const lock = appLock()
  if (!lock) return true
  return path === '/' || lock.paths.some((p) => path === p || path.startsWith(`${p}/`))
}
