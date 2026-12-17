<template>
  <div v-if="wallet" class="space-y-4">
    <p v-if="stale" class="rounded-xl bg-amber-50 text-amber-800 text-sm px-4 py-3">Hors ligne : montants de la dernière connexion.</p>
    <section class="rounded-2xl p-5 text-white" :style="{ backgroundColor: 'var(--app-color)' }">
      <p class="text-sm opacity-80">{{ wallet.cash_in_hand >= 0 ? 'À verser à la caisse' : 'La caisse vous doit' }}</p>
      <p class="text-4xl font-bold mt-1">{{ money(Math.abs(wallet.cash_in_hand)) }}</p>
      <div v-if="wallet.balance && (wallet.balance.advances || wallet.balance.expenses || wallet.balance.pay_kept)" class="mt-3 space-y-1 text-sm opacity-90">
        <div class="flex justify-between"><span>Encaissé</span><span>{{ money(wallet.balance.collected) }}</span></div>
        <div v-if="wallet.balance.advances" class="flex justify-between"><span>+ Avances de la caisse</span><span>{{ money(wallet.balance.advances) }}</span></div>
        <div v-if="wallet.balance.expenses" class="flex justify-between"><span>− Frais payés pour les courses</span><span>{{ money(wallet.balance.expenses) }}</span></div>
        <div v-if="wallet.balance.pay_kept" class="flex justify-between"><span>− Paie gardée sur l'encaissé</span><span>{{ money(wallet.balance.pay_kept) }}</span></div>
      </div>
    </section>

    <!-- Colis non livrés encore en main : à rapporter au dépôt lors du point -->
    <section v-if="parcelsToReturn.length || parcelsKept.length || onTheRoad.length" class="space-y-2">
      <p v-if="onTheRoad.length" class="rounded-xl bg-blue-50 text-blue-900 text-sm px-4 py-3 ring-1 ring-blue-200">
        <Icone nom="livrer" taille="petite" class="inline" /> {{ onTheRoad.length }} course{{ onTheRoad.length > 1 ? 's' : '' }} en chemin : indiquez « livré » ou « échec » avant de faire votre point à la caisse.
      </p>
      <template v-if="parcelsKept.length">
        <h2 class="font-semibold"><Icone nom="en-main" taille="normale" class="inline" /> Colis à garder pour leur livraison ({{ parcelsKept.length }})</h2>
        <div class="m-card divide-y">
          <div v-for="p in parcelsKept" :key="p.id" class="p-4 flex justify-between gap-3">
            <div class="min-w-0">
              <p class="font-medium truncate">{{ p.recipient_name || p.recipient_phone }}</p>
              <p class="text-xs text-slate-600">{{ p.tracking_code }} · {{ p.merchant }}</p>
            </div>
            <p v-if="p.date_to_confirm" class="text-xs text-right text-amber-700"><Icone nom="date" taille="petite" class="inline" /> Date à confirmer</p>
            <p v-else class="text-[13px] text-right text-blue-800">Livraison {{ date(p.kept_for) }}</p>
          </div>
        </div>
        <p class="text-sm text-slate-600 text-center">Gardez-les avec vous : la livraison vous sera confiée le jour prévu.<template v-if="parcelsKept.some((p) => p.date_to_confirm)"> « Date à confirmer » : l'agence vous dira quand le livrer ou le rapporter.</template></p>
      </template>
      <template v-if="parcelsToReturn.length">
        <h2 class="font-semibold"><Icone nom="course" taille="normale" class="inline" /> Colis à rapporter au dépôt ({{ parcelsToReturn.length }})</h2>
        <div class="m-card divide-y">
          <div v-for="p in parcelsToReturn" :key="p.id" class="p-4 flex justify-between gap-3">
            <div class="min-w-0">
              <p class="font-medium truncate">{{ p.recipient_name || p.recipient_phone }}</p>
              <p class="text-xs text-slate-600">{{ p.tracking_code }} · {{ p.merchant }}</p>
            </div>
            <p class="text-xs text-right text-slate-600">{{ p.rescheduled_to ? `Reporté au ${date(p.rescheduled_to)}` : (p.incident || p.status_label) }}</p>
          </div>
        </div>
        <p class="text-sm text-slate-600 text-center">Remettez-les à la caisse ou au dépôt lors de votre point.</p>
      </template>
    </section>

    <!-- Gains et paie : leur propre onglet -->
    <RouterLink to="/livreur/gains" class="tap m-card flex items-center gap-3 p-4 active:bg-slate-50">
      <Icone nom="gain" class="text-slate-600" />
      <span class="flex-1 text-slate-700">Mes gains, ma paie et mes objectifs</span>
      <Icone nom="ouvrir" class="text-slate-500" />
    </RouterLink>

    <section v-if="cashAdvances.length" class="space-y-2">
      <h2 class="font-semibold">Avances reçues de la caisse</h2>
      <div class="m-card divide-y">
        <div v-for="a in cashAdvances" :key="a.id" class="p-4 flex justify-between gap-3">
          <div class="min-w-0">
            <p class="font-medium truncate">{{ a.reason }}</p>
            <p class="text-xs text-slate-600">{{ dateTime(a.given_at) }}<span v-if="a.tracking_code"> · {{ a.tracking_code }}</span></p>
          </div>
          <p class="font-semibold whitespace-nowrap">+ {{ money(a.amount) }}</p>
        </div>
      </div>
    </section>

    <section v-if="wallet.expenses?.length" class="space-y-2">
      <h2 class="font-semibold">Frais que j'ai payés</h2>
      <div class="m-card divide-y">
        <div v-for="e in wallet.expenses" :key="e.id" class="p-4 flex justify-between gap-3">
          <div class="min-w-0">
            <p class="font-medium truncate">{{ e.description }}</p>
            <p class="text-xs text-slate-600">{{ e.tracking_code }} · {{ dateTime(e.created_at) }}</p>
          </div>
          <p class="font-semibold whitespace-nowrap text-emerald-700">− {{ money(e.amount) }}</p>
        </div>
      </div>
      <p class="text-sm text-slate-600 text-center">Déduits de ce que vous versez à la caisse.</p>
    </section>

    <section v-if="wallet.collections.length" class="space-y-2">
      <h2 class="font-semibold">Argent encaissé</h2>
      <div class="m-card divide-y">
        <div v-for="c in wallet.collections" :key="c.id" class="p-4 flex justify-between gap-3">
          <div class="min-w-0">
            <p class="font-medium truncate">{{ c.recipient_name || 'Client' }}</p>
            <p class="text-xs text-slate-600">{{ c.tracking_code }} · {{ c.method_label }} · {{ dateTime(c.collected_at) }}</p>
          </div>
          <p class="font-semibold whitespace-nowrap">{{ money(c.amount_collected) }}</p>
        </div>
      </div>
      <p class="text-sm text-slate-600 text-center">Remettez cet argent à la caisse de l'agence en fin de journée.</p>
    </section>

    <EmptyState v-if="!wallet.parcels?.length && !wallet.collections.length && !wallet.advances?.length && !wallet.expenses?.length" icon="argent" title="Rien à verser" text="L'argent encaissé lors de vos livraisons apparaîtra ici." />
  </div>
  <div v-else-if="error" class="text-center py-10 space-y-3">
    <p class="text-slate-600">{{ error }}</p>
    <button class="m-btn m-btn-secondary" @click="load">Réessayer</button>
  </div>
  <p v-else class="text-center text-slate-400 py-10">Chargement…</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { computed, onMounted, ref } from 'vue'
import { apiErrorMessage } from '../../bootstrap/axios'
import { cachedGet } from '../../composables/useCachedApi'
import EmptyState from '../../components/mobile/EmptyState.vue'
import { date, dateTime, money } from '../../utils/format'

const wallet = ref(null)
const stale = ref(false)
const error = ref('')
const parcelsToReturn = computed(() => (wallet.value?.parcels || []).filter((p) => !p.on_the_road && !p.kept_for))
// Mission ramassage « garde » : colis à garder jusqu'à leur jour de livraison
const parcelsKept = computed(() => (wallet.value?.parcels || []).filter((p) => !p.on_the_road && p.kept_for))
const onTheRoad = computed(() => (wallet.value?.parcels || []).filter((p) => p.on_the_road))
// Avances réelles de la caisse (la paie gardée sur l'encaissé figure dans le solde)
const cashAdvances = computed(() => (wallet.value?.advances || []).filter((a) => !a.pay_kept))

async function load() {
  error.value = ''
  try {
    const { data, stale: offline } = await cachedGet('/courier/wallet')
    wallet.value = data.data
    stale.value = offline
  } catch (e) {
    error.value = apiErrorMessage(e, 'Impossible de charger votre caisse.')
  }
}

onMounted(load)
</script>
