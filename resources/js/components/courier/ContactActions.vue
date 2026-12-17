<template>
  <!-- Appeler, écrire sur WhatsApp, aller sur place : trois grands boutons, au même endroit sur toutes les missions -->
  <div class="grid grid-cols-3 gap-2">
    <a :href="telLink(phone)" :class="btn"><Icone nom="appeler" taille="grande" />Appeler</a>
    <a :href="whatsappLink(phone)" target="_blank" rel="noopener" :class="btn"><Icone nom="message" taille="grande" />WhatsApp</a>
    <a v-if="mapsHref" :href="mapsHref" target="_blank" rel="noopener" :class="btn"><Icone nom="itineraire" taille="grande" />{{ mapsLabel }}</a>
    <span v-else :class="[btn, 'opacity-40']"><Icone nom="itineraire" taille="grande" />Position ?</span>
  </div>
</template>

<script setup>
import Icone from '../ui/Icone.vue'
import { telLink, whatsappLink } from '../../utils/format'

defineProps({
  phone: { type: String, default: '' },
  mapsHref: { type: String, default: null },
  mapsLabel: { type: String, default: 'Itinéraire' },
})

const btn = 'tap flex min-h-[64px] flex-col items-center justify-center gap-1 rounded-2xl bg-slate-100 py-3 text-sm font-semibold text-slate-900 active:bg-slate-200'
</script>
