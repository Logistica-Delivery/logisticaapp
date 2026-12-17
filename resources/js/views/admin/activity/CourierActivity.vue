<template>
  <div class="space-y-4">
    <CoursesTabs />
    <div class="space-y-2">
      <h1 class="text-xl font-bold">Activité des livreurs</h1>
      <!-- Activité commune aux écrans Courses : la liste des livreurs la suit, les écrans détaillés montrent tous les livreurs -->
      <ActivityFilter :note="followsActivity ? 'La liste des livreurs et les cartes suivent ce choix.' : 'Cet écran montre tous les livreurs, quelle que soit l\'activité.'" />
    </div>
    <!-- Écrans détaillés (disponibles, pointages, colis, remontées) : retour à l'écran d'ensemble -->
    <RouterLink v-if="!overview && auth.can('orders.dispatch')" to="/admin/activite" class="inline-block text-sm font-medium text-blue-700 hover:underline">← Activité des livreurs</RouterLink>
    <RouterView v-slot="{ Component }">
      <component :is="Component" embedded />
    </RouterView>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import ActivityFilter from '../../../components/ActivityFilter.vue'
import CoursesTabs from '../../../components/CoursesTabs.vue'
import { useAuthStore } from '../../../stores/auth'

const route = useRoute()
const auth = useAuthStore()
// Écran d'ensemble (liste ou carte) : pas de lien de retour
const overview = computed(() => ['/admin/activite', '/admin/activite/', '/admin/activite/carte'].includes(route.path))
// Liste des livreurs : le seul écran filtré par activité
const followsActivity = computed(() => route.path === '/admin/activite' || route.path === '/admin/activite/')
</script>
