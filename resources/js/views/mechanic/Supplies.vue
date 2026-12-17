<template>
  <div class="space-y-3">
    <p class="text-sm text-slate-600">Les pièces et le matériel que le magasin vous a remis. À la clôture d'une panne, vous indiquez celles que vous avez utilisées.</p>
    <SkeletonList v-if="loading && !lines.length" :rows="4" />
    <p v-else-if="error" class="rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ error }}</p>
    <div v-else-if="lines.length" class="m-card divide-y">
      <div v-for="l in lines" :key="l.item_id" class="flex items-center gap-3 p-3.5">
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600" aria-hidden="true"><Icone nom="magasin" /></span>
        <div class="min-w-0 flex-1">
          <p class="font-semibold">{{ l.name }}</p>
          <p class="truncate text-sm text-slate-600">{{ [l.category_label, l.reference].filter(Boolean).join(' · ') }}</p>
        </div>
        <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-sm font-semibold tabular-nums">{{ l.quantity }} {{ l.unit }}</span>
      </div>
    </div>
    <EmptyState v-else icon="magasin" title="Aucune pièce" text="Le magasin ne vous a encore rien remis. Demandez au responsable du parc." />
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import EmptyState from '../../components/mobile/EmptyState.vue'
import SkeletonList from '../../components/mobile/SkeletonList.vue'
import Icone from '../../components/ui/Icone.vue'

const lines = ref([])
const loading = ref(false)
const error = ref('')

onMounted(async () => {
  loading.value = true
  try {
    lines.value = (await http.get('/mechanic/supplies')).data.data
  } catch (e) {
    error.value = apiErrorMessage(e, 'Dotation pas chargée. Vérifiez votre réseau.')
  } finally {
    loading.value = false
  }
})
</script>
