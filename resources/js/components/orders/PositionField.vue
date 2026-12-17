<template>
  <!-- Position GPS d'une adresse : la carte ne se charge que si on l'ouvre -->
  <div class="text-sm">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
      <span class="inline-flex items-center gap-1 text-slate-700"><Icone nom="position" taille="petite" />{{ label }} :
        <strong>{{ hasPoint ? 'enregistrée' : 'aucune' }}</strong></span>
      <button type="button" class="font-medium text-blue-700 hover:underline" :aria-expanded="open" @click="open = !open">{{ open ? 'Fermer la carte' : hasPoint ? 'Corriger' : 'Placer sur la carte' }}</button>
      <button v-if="hasPoint" type="button" class="font-medium text-red-700 hover:underline" @click="$emit('change', null)">Retirer</button>
    </div>
    <LocationPicker v-if="open" class="mt-2" :model-value="hasPoint ? { lat, lng } : null" :button-class="buttonClass" height="h-56" allow-link @update:model-value="$emit('change', $event)" />
  </div>
</template>

<script setup>
import { computed, defineAsyncComponent, ref } from 'vue'
import Icone from '../ui/Icone.vue'

// La carte (Leaflet) n'est chargée qu'à l'ouverture
const LocationPicker = defineAsyncComponent(() => import('../LocationPicker.vue'))

const props = defineProps({
  label: { type: String, required: true },
  lat: { type: Number, default: null },
  lng: { type: Number, default: null },
  buttonClass: { type: String, default: 'btn-secondary' },
})
defineEmits(['change'])

const open = ref(false)
const hasPoint = computed(() => props.lat !== null && props.lng !== null)
</script>
