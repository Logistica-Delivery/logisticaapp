<template>
  <!-- Double authentification obligatoire (administrateurs, caisse, factures) : à activer avant tout le reste -->
  <div class="min-h-screen grid place-items-center px-4 py-10" :style="{ backgroundColor: spaceColor('admin') }">
    <div class="w-full max-w-md space-y-6">
      <div class="text-center space-y-3">
        <BrandLogo size="lg" :with-name="false" dark class="justify-center" />
        <div>
          <p class="text-xl font-bold text-white">Protégez votre compte</p>
          <p class="text-sm text-white/70">Bonjour {{ auth.user?.name }}. Votre rôle demande une double authentification.</p>
        </div>
      </div>
      <div class="rounded-2xl bg-white p-6 shadow-xl space-y-4" :style="{ '--app-color': spaceColor('admin') }">
        <TwoFactorSettings autostart @enabled="continueToApp" />
        <p class="border-t border-slate-100 pt-3 text-center">
          <button type="button" class="text-sm text-slate-600 hover:underline" @click="logout">Se déconnecter</button>
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import BrandLogo from '../../components/auth/BrandLogo.vue'
import TwoFactorSettings from '../../components/TwoFactorSettings.vue'
import { LOGIN_PAGES } from '../../bootstrap/session'
import { loadBranding, spaceColor } from '../../composables/useBranding'
import { useAuthStore } from '../../stores/auth'

const auth = useAuthStore()
const router = useRouter()

function continueToApp() {
  router.replace(auth.homeRoute)
}

async function logout() {
  await auth.logout()
  router.replace(LOGIN_PAGES.admin)
}

onMounted(() => loadBranding())
</script>
