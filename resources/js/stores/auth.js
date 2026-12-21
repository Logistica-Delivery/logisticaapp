import { defineStore } from 'pinia'
import http from '../bootstrap/axios'
import { disconnectEcho } from '../bootstrap/echo'
import { currentSpace, getCachedUser, getToken, SERVER_SPACES, setCachedUser, setSpace, setToken, spaceForPath } from '../bootstrap/session'
import { homeFor } from '../roles'
import { clearApiCache } from '../composables/useCachedApi'
import { appLock } from '../native'
import { useNotificationStore } from './notifications'

// Profil gardé sur l'appareil (par espace) pour ouvrir l'application sans réseau (PWA hors ligne)
const readCachedUser = getCachedUser
const cacheUser = setCachedUser

// Double authentification : mot de passe (ou lien) accepté, code encore à donner. Gardé le temps du défi
// (5 minutes) dans l'onglet, pour passer d'une page (mot de passe oublié, lien) à la page de connexion.
const CHALLENGE_KEY = 'two_factor_challenge'
function readChallenge() {
  try {
    const value = JSON.parse(sessionStorage.getItem(CHALLENGE_KEY) || 'null')
    return value && value.expires_at > Date.now() ? value : null
  } catch {
    return null
  }
}
function writeChallenge(value) {
  try {
    if (value) sessionStorage.setItem(CHALLENGE_KEY, JSON.stringify(value))
    else sessionStorage.removeItem(CHALLENGE_KEY)
  } catch {
    // Stockage indisponible (navigation privée) : le défi reste en mémoire
  }
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: null,
    token: getToken() || null,
    twoFactorChallenge: readChallenge(),
  }),

  getters: {
    isAuthenticated: (state) => !!state.token,
    // Compte qui doit activer la double authentification avant tout le reste
    mustEnableTwoFactor: (state) => !!state.user?.two_factor_required && !state.user?.two_factor_enabled,
    // Rôle sur mesure : compté comme un rôle de l'équipe pour les espaces
    role: (state) => (state.user?.role_custom ? 'staff_custom' : state.user?.role ?? null),
    homeRoute: (state) => homeFor(state.user?.role_custom ? 'staff_custom' : state.user?.role),
    // Une liste de droits : l'un d'eux suffit
    can: (state) => (permission) => [permission].flat().some((p) => (state.user?.permissions ?? []).includes(p)),
  },

  actions: {
    async login({ login, password }) {
      const { data } = await http.post('/auth/login', {
        login,
        password,
        device_name: navigator.userAgent.slice(0, 100),
        // Seuls les comptes de l'espace de cette page de connexion y entrent (contrôlé par le serveur)
        space: SERVER_SPACES[currentSpace()],
      })

      // Double authentification : le code est demandé avant d'ouvrir la session
      if (data.two_factor) {
        this.startSession(data)
        return
      }

      // Application livreur ou client (installée ou Android) : seuls les comptes de son espace
      const lock = appLock()
      if (lock && !lock.roles.includes(data.user?.role)) {
        await http.post('/auth/logout', null, { headers: { Authorization: `Bearer ${data.token}` } }).catch(() => {})
        throw Object.assign(new Error(lock.other), { response: { data: { message: lock.other } } })
      }

      this.openSession(data)
    },

    /**
     * Session ouverte par le serveur, ou défi de double authentification (code à donner).
     * Rend false quand le code est attendu : l'appelant renvoie vers la page de connexion qui le demande.
     */
    startSession(data) {
      if (data?.two_factor) {
        this.twoFactorChallenge = { challenge: data.challenge, expires_at: Date.now() + (data.expires_in ?? 300) * 1000 }
        writeChallenge(this.twoFactorChallenge)
        return false
      }
      this.openSession(data)
      return true
    },

    /** Code de l'application d'authentification, ou code de secours */
    async verifyTwoFactor(code) {
      const { data } = await http.post('/auth/two-factor/verify', {
        challenge: this.twoFactorChallenge?.challenge,
        code,
      }).catch((error) => {
        // Défi épuisé ou expiré : retour au mot de passe
        if (/expiré|Trop de codes/.test(error.response?.data?.message ?? '')) this.cancelTwoFactor()
        throw error
      })
      this.cancelTwoFactor()
      this.openSession(data)
    },

    cancelTwoFactor() {
      this.twoFactorChallenge = null
      writeChallenge(null)
    },

    // Session ouverte par le serveur : connexion, fin d'inscription, nouveau mot de passe
    openSession({ token, user }) {
      // Rangée dans l'espace du compte (mot de passe oublié, inscription : pages communes)
      setSpace(spaceForPath(homeFor(user?.role_custom ? 'staff_custom' : user?.role)))
      this.token = token
      this.user = user
      setToken(token)
      cacheUser(user)
    },

    /**
     * Page d'un autre espace (ex. espace livreur ouvert après l'espace client) : on reprend la
     * session de cet espace, jamais celle de l'autre.
     */
    useSpace(space) {
      if (!setSpace(space)) return
      disconnectEcho()
      clearApiCache()
      // Cloche de l'autre compte : rechargée pour le nouvel espace
      useNotificationStore().reset()
      this.token = getToken() || null
      this.user = null
    },

    /**
     * Recharge le profil. Sans réseau, reprend le profil gardé sur l'appareil ;
     * seule une session refusée par le serveur (401) entraîne la déconnexion.
     */
    async fetchUser() {
      try {
        const { data } = await http.get('/auth/me')
        this.user = data.data
        cacheUser(data.data)
      } catch (error) {
        const cached = readCachedUser()
        if (!error.response && cached) {
          this.user = cached
          return
        }
        throw error
      }
    },

    async logout() {
      try {
        if (this.token) await http.post('/auth/logout')
      } finally {
        this.clear()
      }
    },

    clear() {
      disconnectEcho()
      this.user = null
      this.token = null
      setToken(null)
      clearApiCache()
      useNotificationStore().reset()
      cacheUser(null)
    },
  },
})
