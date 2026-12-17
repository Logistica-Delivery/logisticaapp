<template>
  <div class="min-h-screen flex flex-col px-5 pt-14 pb-8" :style="{ paddingTop: 'max(3.5rem, env(safe-area-inset-top))', background: `linear-gradient(to bottom, rgba(0,0,0,.18), rgba(255,255,255,.06)), ${spaceColor('livreur')}` }">
    <div class="text-center space-y-3 text-white">
      <BrandLogo size="lg" :with-name="false" dark class="justify-center" />
      <p class="text-2xl font-bold">{{ branding.name }}</p>
      <p class="text-white/80"><Icone nom="livreur" taille="petite" class="inline align-[-0.15em]" /> Espace livreur</p>
    </div>
    <div class="mt-8 w-full max-w-sm mx-auto rounded-3xl bg-white p-6 shadow-2xl">
      <LoginForm tone="courier" />
    </div>
    <div class="mt-4 w-full max-w-sm mx-auto">
      <InstallBanner app="livreur" />
      <!-- Dans le navigateur : l'application Android à télécharger (page du site, hors de l'application) -->
      <a v-if="!nativeApp" href="/application-livreur" class="mt-3 block text-center text-sm text-white/90 underline"><Icone nom="mobile" taille="petite" class="inline align-[-0.15em]" /> Télécharger l'application Android</a>
    </div>
  </div>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { onMounted } from 'vue'
import BrandLogo from '../../components/auth/BrandLogo.vue'
import LoginForm from '../../components/auth/LoginForm.vue'
import InstallBanner from '../../components/mobile/InstallBanner.vue'
import { branding, loadBranding, spaceColor } from '../../composables/useBranding'
import { nativeApp } from '../../native'

onMounted(() => loadBranding())
</script>
