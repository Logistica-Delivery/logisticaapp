<template>
  <!-- Activité des livreurs en un écran : les livreurs (liste ou carte) à gauche, ce qui demande l'attention à droite -->
  <!-- Deux colonnes dès 1360 px : en dessous, « À surveiller » passe sous la liste (la liste garde toutes ses colonnes) -->
  <div class="grid items-start gap-5 min-[1360px]:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
    <div class="min-w-0 space-y-3">
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="flex-1 text-lg font-bold">Les livreurs</h2>
        <div class="flex rounded-lg bg-slate-200 p-1 text-sm" role="group" aria-label="Affichage des livreurs">
          <RouterLink :to="{ path: '/admin/activite', query: listQuery }" :class="['rounded-md px-4 py-1.5', view === 'liste' ? 'bg-white font-semibold shadow-sm' : 'text-slate-700']" :aria-current="view === 'liste' ? 'page' : undefined">Liste</RouterLink>
          <RouterLink :to="{ path: '/admin/activite/carte', query: $route.query }" :class="['rounded-md px-4 py-1.5', view === 'carte' ? 'bg-white font-semibold shadow-sm' : 'text-slate-700']" :aria-current="view === 'carte' ? 'page' : undefined">Carte</RouterLink>
        </div>
      </div>
      <DailyTracking v-if="view === 'liste'" embedded stacked />
      <CourierMap v-else embedded />
    </div>
    <aside class="space-y-4" aria-label="À surveiller">
      <FieldReportsFeed v-if="auth.can('field_events.manage')" />
      <HeldOverdueCard />
      <FreeCouriersCard />
      <!-- Écrans détaillés : liens (plus d'onglets) -->
      <nav v-if="details.length" class="card p-4" aria-label="Écrans détaillés">
        <p class="mb-2 text-sm font-semibold text-slate-600">Écrans détaillés</p>
        <ul class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
          <li v-for="d in details" :key="d.to">
            <RouterLink :to="d.to" class="font-medium text-blue-700 hover:underline">{{ d.label }}</RouterLink>
            <span v-if="d.badge" :class="['ml-1 rounded-full px-1.5 text-xs font-semibold text-white', d.tone === 'orange' ? 'bg-amber-700' : 'bg-red-600']">{{ d.badge > 99 ? '99+' : d.badge }}</span>
          </li>
        </ul>
      </nav>
    </aside>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import FieldReportsFeed from '../../../components/activity/FieldReportsFeed.vue'
import FreeCouriersCard from '../../../components/activity/FreeCouriersCard.vue'
import HeldOverdueCard from '../../../components/activity/HeldOverdueCard.vue'
import { useAuthStore } from '../../../stores/auth'
import { useFieldReportStore } from '../../../stores/fieldReports'
import { useHeldParcelStore } from '../../../stores/heldParcels'
import { ACTIVITY_DETAIL_SCREENS } from '../../../utils/courierActivity'
import CourierMap from '../CourierMap.vue'
import DailyTracking from './DailyTracking.vue'

/**
 * Courses › Activité des livreurs : les chiffres de l'équipe et les livreurs (liste du jour ou carte), avec à côté les
 * remontées terrain à traiter en direct, les colis gardés trop longtemps et les livreurs libres près de colis à ramasser.
 */
defineProps({ view: { type: String, default: 'liste' }, embedded: { type: Boolean, default: false } })

const route = useRoute()
const auth = useAuthStore()
const fieldReports = useFieldReportStore()
const heldParcels = useHeldParcelStore()

// La carte garde le livreur suivi (?livreur=) ; la liste garde le jour
const listQuery = computed(() => (route.query.date ? { date: route.query.date } : {}))
const details = computed(() => {
  const badges = {
    '/admin/activite/colis': { badge: heldParcels.counts.overdue, tone: 'orange' },
    '/admin/activite/remontees': { badge: fieldReports.badge },
  }
  return ACTIVITY_DETAIL_SCREENS.filter((d) => auth.can(d.permission)).map((d) => ({ ...d, ...badges[d.to] }))
})
</script>
