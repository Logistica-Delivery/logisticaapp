<template>
  <div v-if="order" class="space-y-4">
    <!-- L'essentiel : où en est la course, en une phrase -->
    <section class="m-card p-4 space-y-4">
      <div class="flex items-start gap-3">
        <ColorIcon :name="state.art" :size="52" />
        <div class="min-w-0 flex-1">
          <p :class="['text-lg font-bold leading-snug flex items-start gap-2', state.color]">
            <StatusIcon :name="state.icon" class="h-[18px] w-[18px] shrink-0 mt-[5px]" /><span>{{ headline }}</span>
          </p>
          <p v-if="subline" class="text-sm text-slate-600">{{ subline }}</p>
          <button class="mt-0.5 font-mono text-xs text-slate-400" @click="copy(order.tracking_code)">{{ order.tracking_code }} ⧉</button>
        </div>
      </div>
      <OrderProgress :status="order.status" :incident="order.last_incident?.label" :rescheduled-to="order.delivery.scheduled_date" :shipping="order.is_shipping" :activity="order.activity" />
      <!-- Livrée un autre jour que prévu au départ -->
      <p v-if="order.status === 'delivered' && order.delivery.first_date && order.delivery.scheduled_date && order.delivery.first_date !== order.delivery.scheduled_date" class="rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-700">
        Livrée le <strong>{{ longDay(order.delivery.scheduled_date) }}</strong> · prévue d'abord le {{ longDay(order.delivery.first_date) }}
      </p>
      <p v-if="plannedDay" class="flex items-center gap-2 rounded-xl bg-sky-50 px-3 py-2 text-sm text-sky-900"><StatusIcon name="calendar" class="h-4 w-4 shrink-0" /><span>Livraison prévue le <strong>{{ plannedDay }}</strong><template v-if="order.delivery.time"> à <strong>{{ clockTime(order.delivery.time) }}</strong></template></span></p>
      <p v-else-if="order.delivery.time && !isFinal" class="flex items-center gap-2 rounded-xl bg-sky-50 px-3 py-2 text-sm text-sky-900"><Icone nom="rappel" taille="petite" /><span>Le destinataire veut être livré à <strong>{{ clockTime(order.delivery.time) }}</strong></span></p>
      <!-- Consignes du destinataire données au livreur -->
      <div v-if="order.instructions?.length && !isFinal" class="rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-700 space-y-0.5">
        <p v-for="c in order.instructions" :key="c.id">{{ c.label }}<template v-if="c.note"> : <strong>{{ c.note }}</strong></template></p>
      </div>

      <!-- Note de suivi de l'agence, quand elle est montrée au client (Réglages › Motifs) -->
      <p v-if="order.follow_up" class="rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-700"><Icone nom="epingle" taille="petite" class="inline align-[-0.15em]" /> <strong>{{ order.follow_up.label }}</strong><template v-if="order.follow_up.note"> · {{ order.follow_up.note }}</template></p>
      <RouterLink v-if="order.renewed_from" :to="`/marchand/courses/${order.renewed_from.id}`" class="flex items-center gap-1 text-xs text-slate-600"><Icone nom="repeter" taille="petite" />Reconduite de {{ order.renewed_from.tracking_code }}</RouterLink>

      <!-- Demande d'un agent : en attente du chef de service, qui la valide ou la refuse ici -->
      <div v-if="order.approval?.awaiting" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 space-y-2">
        <p><Icone nom="main" taille="petite" class="inline align-[-0.15em]" /> <strong>En attente de validation</strong> par le chef de service<template v-if="order.department"> ({{ order.department.name }})</template>. Elle part à l'agence dès qu'elle est validée.</p>
        <div v-if="order.approval.can_decide" class="grid grid-cols-2 gap-2">
          <button class="m-btn-primary py-2" :disabled="busy" @click="approve(true)"><Icone nom="valider" />Valider</button>
          <button class="m-btn-secondary py-2" :disabled="busy" @click="approve(false)">Refuser</button>
        </div>
      </div>
      <p v-else-if="order.approval?.approved_at" class="text-xs text-slate-600">Validée par {{ order.approval.approved_by || 'le chef de service' }}.</p>

      <!-- Report ou retour signalé par le livreur : le client confirme ou refuse -->
      <ProposalCard v-if="order.proposal" mobile :order-id="order.id" :proposal="order.proposal" @updated="(o) => (order = o)" />

      <!-- Échec de livraison : la décision d'abord (seulement si elle est encore attendue) -->
      <div v-if="order.needs_decision && !order.proposal" class="grid grid-cols-2 gap-2">
        <button class="m-btn-primary py-3" @click="openReschedule"><Icone nom="date" />Reporter</button>
        <button class="m-btn-secondary py-3" @click="openEdit(true)"><Icone nom="modifier" />Corriger et relivrer</button>
        <button class="m-btn-secondary py-3 col-span-2" @click="sheet = 'return'"><Icone nom="retour" />Faire revenir le colis</button>
      </div>
      <!-- Décision prise : on peut encore la changer tant qu'aucun livreur n'est reparti -->
      <p v-else-if="canChangeDecision" class="text-sm text-slate-600">
        Décision prise. <button class="font-semibold text-[var(--app-color)]" @click="openReschedule">Changer la décision</button>
      </p>

      <!-- Actions utiles en un toucher -->
      <div :class="['grid gap-2 text-center text-xs font-medium', courier ? 'grid-cols-3' : 'grid-cols-2']">
        <a :href="telLink(order.recipient.phone)" class="tap flex flex-col items-center gap-1 rounded-2xl bg-[#F7F8FA] py-3 active:scale-[.98] transition"><ColorIcon name="telephone" :size="34" :tile="false" />Destinataire</a>
        <a v-if="courier" :href="telLink(courier.phone)" class="tap flex flex-col items-center gap-1 rounded-2xl bg-[#F7F8FA] py-3 active:scale-[.98] transition"><ColorIcon name="moto" :size="34" :tile="false" />{{ courier.name.split(' ')[0] }}</a>
        <a v-if="!isFinal" :href="whatsappShare" target="_blank" class="tap flex flex-col items-center gap-1 rounded-2xl bg-[#E3F7EE] py-3 text-emerald-800 active:scale-[.98] transition"><ColorIcon name="whatsapp" :size="34" :tile="false" />Envoyer le suivi</a>
        <button v-else class="tap flex flex-col items-center gap-1 rounded-2xl bg-[#F7F8FA] py-3 active:scale-[.98] transition" @click="copy(trackingUrl)"><ColorIcon name="partage" :size="34" :tile="false" />Lien de suivi</button>
      </div>
    </section>

    <!-- Course terminée : noter le livreur (si l'entreprise le propose) -->
    <section v-if="myRating && (myRating.can_rate || myRating.rating)" class="m-card p-4 flex items-center gap-3">
      <div class="min-w-0 flex-1">
        <p class="text-sm text-slate-600">{{ myRating.rating ? 'Votre note' : 'Comment s\'est passée la course ?' }}<template v-if="myRating.courier"> · {{ myRating.courier.name }}</template></p>
        <StarRating :model-value="myRating.rating?.stars ?? 0" readonly size="h-6 w-6" />
      </div>
      <button v-if="myRating.can_rate" type="button" class="tap shrink-0 rounded-xl bg-brand-grad px-4 py-2.5 text-sm font-semibold text-white" @click="rater.openSheet()">
        {{ myRating.rating ? 'Modifier' : 'Noter' }}
      </button>
    </section>
    <RatingSheet
      v-if="myRating"
      :open="rater.state.open" :criteria="rater.state.criteria" :rating="myRating.rating" :activity="order.activity"
      :courier-id="myRating.courier?.id" :preference="myRating.preference" :saving="rater.state.saving" :error="rater.state.error"
      :title="myRating.courier ? `Noter ${myRating.courier.name}` : 'Noter le livreur'"
      @close="rater.state.open = false" @save="saveRating" @preference="setPreference"
    />

    <!-- Code à donner au livreur (tant que la course n'est pas terminée) -->
    <section v-if="!isFinal" class="m-card p-4 flex items-center justify-between">
      <div>
        <p class="text-sm text-slate-600">Code de livraison du destinataire</p>
        <p class="font-mono text-2xl font-bold tracking-[0.3em]">{{ order.delivery_code }}</p>
      </div>
      <button class="rounded-xl bg-slate-100 px-3 py-2 text-sm font-medium" @click="copy(order.delivery_code)">Copier</button>
    </section>

    <!-- Destinataire -->
    <section class="m-card p-4 space-y-1">
      <div class="flex justify-between">
        <p class="text-sm text-slate-600">Destinataire</p>
        <button v-if="canEdit" class="text-sm font-medium text-[var(--app-color)]" @click="openEdit">Modifier</button>
      </div>
      <div class="flex items-center gap-3 pt-1">
        <ColorIcon :name="order.to_department || order.activity === 'distribution' ? 'departement' : 'profil'" :size="40" />
        <p class="min-w-0 flex-1 truncate font-semibold text-lg">{{ order.recipient.name || '—' }}</p>
      </div>
      <div class="flex items-center gap-3 pt-1 text-sm">
        <ColorIcon name="telephone" :size="40" />
        <span class="flex flex-wrap gap-x-3">
          <a :href="telLink(order.recipient.phone)" class="text-brand font-semibold">{{ localPhone(order.recipient.phone) }}</a>
          <a v-if="order.recipient.phone2" :href="telLink(order.recipient.phone2)" class="text-brand">{{ localPhone(order.recipient.phone2) }}</a>
        </span>
      </div>
      <div class="flex items-center gap-3 pt-1">
        <ColorIcon name="lieu" :size="40" />
        <span class="min-w-0">{{ order.delivery.zone_name }}<span v-if="order.delivery.address"> · {{ order.delivery.address }}</span>
          <span v-if="order.delivery.landmark" class="block text-sm text-slate-600">Repère : {{ order.delivery.landmark }}</span></span>
      </div>
    </section>

    <!-- Articles -->
    <section v-if="order.items?.length || order.from_warehouse" class="m-card p-4 space-y-1 text-sm">
      <p class="text-sm text-slate-600"><Icone v-if="order.from_warehouse" nom="depot" taille="petite" class="inline align-[-0.15em]" /> {{ order.from_warehouse ? `Préparée à ${order.pickup.hub_name}` : 'Articles' }}</p>
      <p v-for="item in order.items" :key="item.id">
        <strong>{{ item.quantity }} ×</strong> {{ item.label }}
        <span v-if="item.stock_state === 'reserved'" class="text-xs text-amber-700">· réservé</span>
        <span v-else-if="item.stock_state === 'released'" class="text-xs text-slate-600">· remis en stock</span>
      </p>
    </section>

    <!-- L'argent de la course : ce qui vous revient -->
    <section class="m-card p-4 space-y-2 text-sm">
      <h2 class="flex items-center gap-2.5 font-semibold text-base"><ColorIcon :name="billedOrder ? 'facture' : 'argent'" :size="34" />{{ billedOrder ? 'La facturation de la course' : 'L\'argent de la course' }}</h2>
      <div v-if="billedOrder" class="flex justify-between">
        <span class="text-slate-600">Activité</span><span>{{ order.activity_label }} · rien à encaisser</span>
      </div>
      <div v-else class="flex justify-between">
        <span class="text-slate-600">{{ collected !== null ? 'Encaissé chez le destinataire' : 'À encaisser chez le destinataire' }}</span>
        <span>{{ money(collected ?? order.amounts.cod_amount) }}</span>
      </div>
      <div v-if="order.billing" class="flex justify-between">
        <span class="text-slate-600">Livraison ({{ shipmentLabel(order.package) }}<template v-if="order.package.delivery_delay">, {{ order.package.delivery_delay.replace('h', ' h') }}</template>)</span>
        <span>{{ order.billing.basis === 'forfait' ? 'forfait' : money(order.billing.amount) }} · facture du mois</span>
      </div>
      <div v-else class="flex justify-between">
        <span class="text-slate-600">Livraison (payée par {{ order.amounts.fee_payer === 'recipient' ? 'le destinataire' : 'vous' }})</span>
        <span>− {{ money(order.amounts.total_fees) }}</span>
      </div>
      <div v-if="order.is_shipping" class="flex justify-between">
        <span class="inline-flex items-center gap-1.5 text-slate-600"><Icone nom="expedition" taille="petite" />Expédition</span>
        <span>− {{ order.shipping.fee !== null ? money(order.shipping.fee) : (order.shipping.fee_estimate ? '≈ ' + money(order.shipping.fee_estimate) : 'au réel') }}</span>
      </div>
      <div v-if="expensesTotal" class="flex justify-between">
        <span class="text-slate-600">Autres frais</span><span>− {{ money(expensesTotal) }}</span>
      </div>
      <div v-if="showNet && !billedOrder" class="flex justify-between items-baseline border-t pt-2">
        <span class="font-semibold">{{ order.status === 'delivered' ? 'Pour vous' : 'Pour vous, une fois livrée' }}</span>
        <span :class="['text-xl font-bold', net < 0 ? 'text-red-600' : 'text-emerald-700']">{{ money(net) }}</span>
      </div>
    </section>

    <DepartmentTrace :order="order" mobile />

    <!-- Frais facturés au client -->
    <section v-if="order.expenses?.length" class="m-card p-4 space-y-2 text-sm">
      <h2 class="font-semibold text-base">Frais de la course</h2>
      <div v-for="e in order.expenses" :key="e.id" :class="['flex justify-between gap-3', e.cancelled_at ? 'line-through text-slate-400' : '']">
        <span class="text-slate-600">{{ e.description }}</span><span class="whitespace-nowrap">− {{ money(e.amount) }}</span>
      </div>
      <p class="text-slate-600 text-xs">Déduits de votre point.</p>
    </section>

    <!-- Expédition -->
    <section v-if="order.is_shipping && order.shipping.carrier" class="m-card p-4 space-y-1 text-sm">
      <h2 class="flex items-center gap-1.5 font-semibold text-base"><Icone nom="expedition" />Colis expédié</h2>
      <p>Par <strong>{{ order.shipping.carrier }}</strong><span v-if="order.shipping.reference"> · ticket {{ order.shipping.reference }}</span></p>
      <p class="text-slate-600">Frais d'expédition de {{ money(order.shipping.fee) }} déduits de votre point.</p>
    </section>

    <!-- Le colis revient : pourquoi -->
    <section v-if="order.return_requested && order.return_cause_label && !['returned', 'cancelled', 'rejected', 'lost'].includes(order.status)" class="rounded-[22px] bg-violet-50 p-4 text-sm font-semibold text-violet-900 ring-1 ring-violet-200">
      <Icone nom="retour" taille="petite" class="inline align-[-0.15em]" /> {{ order.return_cause_label }}
    </section>

    <!-- Annulée ou refusée : par qui et pourquoi -->
    <section v-if="order.cancellation" class="rounded-[22px] bg-white p-4 shadow-sm ring-1 ring-slate-100">
      <p class="text-[13px] font-extrabold text-[#E54A6E]">{{ order.cancellation.rejected ? 'Course refusée' : 'Course annulée' }}</p>
      <p class="mt-1 font-semibold">
        {{ order.cancellation.by === 'merchant' ? `Annulée par ${order.cancellation.name || 'vous'}` : `Par ${order.cancellation.name || 'l\'entreprise de livraison'}${order.cancellation.role ? ` (${order.cancellation.role})` : ''}` }}
      </p>
      <div v-if="order.cancellation.reason_label || order.cancellation.note" class="mt-2 rounded-xl bg-slate-50 p-3 text-sm">
        <p v-if="order.cancellation.reason_label" class="font-medium">{{ order.cancellation.reason_label }}</p>
        <p v-if="order.cancellation.note" class="text-slate-600">« {{ order.cancellation.note }} »</p>
      </div>
    </section>

    <!-- Pas ramassé à sa date : l'agence attend une nouvelle date (ou l'annulation) -->
    <section v-if="order.to_reschedule" class="rounded-[22px] bg-[#FFF7EB] p-4 ring-1 ring-[#FFD89A]">
      <div class="flex items-center gap-3">
        <ColorIcon name="aregler" :size="44" />
        <div class="min-w-0">
          <p class="flex items-center gap-1.5 font-bold"><Icone nom="date" taille="petite" />Colis à reporter</p>
          <p class="text-sm text-slate-600">Pas ramassé à la date prévue. Choisissez une nouvelle date.</p>
        </div>
      </div>
      <div class="mt-3 grid grid-cols-3 gap-2">
        <button class="m-btn-primary !py-3 !text-[14px]" :disabled="busy" @click="setNewDate(todayIso)">Aujourd'hui</button>
        <button class="m-btn-secondary !py-3 !text-[14px]" @click="openNewDate()">Autre date</button>
        <button class="m-btn-secondary !py-3 !text-[14px] !text-red-700" @click="sheet = 'cancel'">Annuler</button>
      </div>
    </section>

    <!-- Autres actions -->
    <section v-if="!isFinal" class="space-y-2">
      <button class="m-btn-secondary" @click="sheet = 'note'"><Icone nom="message" />Écrire au livreur / à l'agence</button>
      <button v-if="!order.needs_decision && !beforePickup && !order.return_requested" class="m-btn-secondary" @click="sheet = 'return'"><Icone nom="retour" />Demander le retour du colis</button>
      <button v-if="beforePickup" class="m-btn-secondary text-red-600" @click="sheet = 'cancel'">Annuler la course</button>
    </section>

    <!-- Étiquette à coller sur le colis ou le pli -->
    <RouterLink v-if="canPrintLabel" :to="`/etiquette/${order.id}`" class="m-btn-secondary flex items-center justify-center gap-2">
      <Icone nom="imprimer" />{{ order.label?.printed_at ? 'Réimprimer l\'étiquette' : 'Imprimer l\'étiquette' }}<span v-if="!order.label?.printed_at && order.label?.settings?.client_print === 'required'" class="rounded-full bg-amber-100 px-2 text-xs text-amber-800">avant le ramassage</span>
    </RouterLink>

    <!-- Revenue, annulée ou en échec : la refaire partir (nouvelle course liée) -->
    <section v-if="canRenew" class="space-y-2">
      <button class="m-btn-secondary" @click="sheet = 'renew'"><Icone nom="repeter" />Reconduire la course</button>
    </section>

    <!-- Historique : l'essentiel, le détail complet à un toucher -->
    <section class="m-card p-4">
      <h2 class="font-semibold mb-3">Historique</h2>
      <MerchantHistory v-if="!fullHistory" :events="[...order.events].reverse()" />
      <OrderTimeline v-else :events="[...order.events].reverse()" />
      <button class="mt-3 text-sm font-medium text-[var(--app-color)]" @click="fullHistory = !fullHistory">{{ fullHistory ? 'Voir l\'essentiel' : 'Voir le détail complet' }}</button>
    </section>

    <!-- Feuilles d'action -->
    <BottomSheet :open="sheet === 'reschedule'" title="Quand relivrer ?" @close="sheet = null">
      <div class="space-y-3">
        <ChoiceChips v-model="when" :options="deliveryOptions" :columns="3" label="Jour de la nouvelle livraison" />
        <p v-if="closed" class="text-xs text-slate-600"><Icone nom="jour-ferme" taille="petite" class="inline align-[-0.15em]" /> {{ closedReason }}.</p>
        <input v-if="when === 'other'" v-model="reschedule.delivery_scheduled_date" type="date" :min="minDate" class="m-input" aria-label="Jour de la nouvelle livraison">
        <p v-if="dateSummary" class="text-sm font-semibold text-slate-700">{{ dateSummary.replace('Votre course sera livrée', 'Nouvelle livraison') }}</p>
        <textarea v-model="reschedule.note" rows="2" class="m-input" placeholder="Message (facultatif) : ex. le destinataire sera là après 17h" />
        <button class="m-btn-primary" :disabled="busy || !dateChosen" @click="doReschedule">Confirmer la relivraison</button>
        <button v-if="!order.return_requested" class="w-full text-sm font-medium text-slate-600 py-1" @click="sheet = 'return'">Plutôt faire revenir le colis</button>
      </div>
    </BottomSheet>

    <BottomSheet :open="sheet === 'new-date'" title="Nouvelle date de livraison" @close="sheet = null">
      <form class="space-y-3" @submit.prevent="setNewDate(newDate)">
        <input v-model="newDate" type="date" class="m-input" :min="todayIso" :max="maxRescheduleDate" required aria-label="Nouvelle date de livraison">
        <p class="text-xs text-slate-600">Jusqu'au {{ new Date(`${maxRescheduleDate}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }) }}. Le livreur passera ce jour-là.</p>
        <button class="m-btn-primary" :disabled="busy || !newDate">Valider</button>
      </form>
    </BottomSheet>

    <BottomSheet :open="sheet === 'return'" title="Demander le retour" @close="sheet = null">
      <div class="space-y-3">
        <p class="text-slate-600">Le colis vous sera rapporté. Des frais de retour peuvent s'appliquer.</p>
        <textarea v-model="noteText" rows="2" class="m-input" placeholder="Raison (facultatif)" />
        <button class="m-btn-primary" :disabled="busy" @click="doReturn">Demander le retour</button>
      </div>
    </BottomSheet>

    <BottomSheet :open="sheet === 'cancel'" title="Annuler la course ?" @close="sheet = null">
      <div class="space-y-3">
        <CancelReasonPicker v-if="sheet === 'cancel'" v-model="cancelCode" v-model:note="noteText" mobile />
        <button class="m-btn-danger" :disabled="busy || !cancelCode || (cancelCode === 'other' && !noteText.trim())" @click="doCancel">Oui, annuler la course</button>
        <button class="m-btn-secondary" @click="sheet = null">Non, garder</button>
      </div>
    </BottomSheet>

    <BottomSheet :open="sheet === 'renew'" title="Reconduire la course" @close="sheet = null">
      <div class="space-y-3">
        <p class="text-slate-600">Une nouvelle course identique part (même destinataire, même envoi). Celle-ci reste comptée.</p>
        <label class="m-label" for="renew-date">Jour de livraison (facultatif)</label>
        <input id="renew-date" v-model="renewDate" type="date" :min="today()" class="m-input">
        <textarea v-model="noteText" rows="2" class="m-input" placeholder="Note (facultatif) : ex. cachet ajouté" />
        <button class="m-btn-primary" :disabled="busy" @click="doRenew">Reconduire</button>
      </div>
    </BottomSheet>

    <BottomSheet :open="sheet === 'note'" title="Envoyer un message" @close="sheet = null">
      <div class="space-y-3">
        <textarea v-model="noteText" rows="3" class="m-input" placeholder="Ex. : le destinataire préfère être livré au bureau" />
        <button class="m-btn-primary" :disabled="busy || !noteText.trim()" @click="doNote">Envoyer</button>
      </div>
    </BottomSheet>

    <BottomSheet :open="sheet === 'edit'" title="Modifier la course" @close="sheet = null">
      <OrderEditForm :order="order" mobile @saved="editSaved" @refreshed="order = $event" @cancel="sheet = null" />
    </BottomSheet>
  </div>
  <p v-else class="text-center text-slate-400 py-10">{{ error || 'Chargement…' }}</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import OrderEditForm from '../../components/orders/OrderEditForm.vue'
import { canEditOrder } from '../../utils/orderEdit'
import CancelReasonPicker from '../../components/CancelReasonPicker.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import OrderTimeline from '../../components/OrderTimeline.vue'
import ProposalCard from '../../components/ProposalCard.vue'
import OrderProgress from '../../components/mobile/OrderProgress.vue'
import ColorIcon from '../../components/mobile/ColorIcon.vue'
import MerchantHistory from '../../components/mobile/MerchantHistory.vue'
import { merchantStatus } from '../../utils/merchantStatus'
import StatusIcon from '../../components/mobile/StatusIcon.vue'
import { longDay, useDeliveryDate } from '../../composables/useDeliveryDate'
import BottomSheet from '../../components/mobile/BottomSheet.vue'
import ChoiceChips from '../../components/mobile/ChoiceChips.vue'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { orderChanges, lastOrderChange } from '../../composables/useRealtime'
import DepartmentTrace from '../../components/departments/DepartmentTrace.vue'
import { hour as clockTime, localPhone, money, shipmentLabel, telLink, today } from '../../utils/format'
import { BEFORE_PICKUP, FINAL } from '../../utils/workflow'
import { siteOrigin } from '../../native'
import StarRating from '../../components/StarRating.vue'
import RatingSheet from '../../components/client/RatingSheet.vue'
import { useCourierRating } from '../../composables/useCourierRating'
import { promptDialog } from '../../composables/useDialog'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toasts = useToastStore()

const order = ref(null)
// Distribution, MAD : rien à encaisser, la course passe sur la facture du mois
const billedOrder = computed(() => !!order.value?.activity && order.value.activity !== 'ecommerce')
const error = ref('')
const sheet = ref(null)
const busy = ref(false)
const noteText = ref('')
const reschedule = reactive({ delivery_scheduled_date: null, note: '' })
// Jours de relivraison : mêmes règles que la nouvelle course (« Aujourd'hui » grisé si la journée est fermée)
const { when, options: deliveryOptions, closed, closedReason, minDate, summary: dateSummary, isChosen: dateChosen, load: loadDeliveryDay, reset: resetDate } = useDeliveryDate(reschedule)
// Après « Corriger et relivrer », le choix du jour suit l'enregistrement
const relivrer = ref(false)

const fullHistory = ref(false)

const isFinal = computed(() => FINAL.includes(order.value?.status))
// Étiquette : pas pour un client dont l'agence imprime les étiquettes (réglage)
const canPrintLabel = computed(() => auth.can('orders.create') && order.value?.label?.settings?.client_print !== 'no' && !['cancelled', 'rejected'].includes(order.value?.status))
const canRenew = computed(() => auth.can('orders.create') && ['returned', 'cancelled', 'delivery_failed'].includes(order.value?.status))
const renewDate = ref(null)
const state = computed(() => merchantStatus(order.value))

// « mardi 20 octobre » ou « aujourd'hui » / « hier »
const dayWord = (value) => {
  const d = new Date(value)
  const diff = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(d).setHours(0, 0, 0, 0)) / 86400000)
  return diff === 0 ? 'aujourd\'hui' : diff === 1 ? 'hier' : `le ${d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })}`
}
const hour = (value) => new Date(value).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
const recipientName = computed(() => order.value.recipient.name || order.value.recipient.phone)

// Phrase en tête : ce qui compte pour le client
const headline = computed(() => {
  const o = order.value
  if (o.status === 'delivered') return o.is_shipping ? `Expédiée pour ${recipientName.value}` : `Livrée à ${recipientName.value}`
  if (o.status === 'out_for_delivery') return `En route vers ${recipientName.value}`
  return state.value.text
})
const subline = computed(() => {
  const o = order.value
  // Distribution, MAD : qui a reçu la course (preuve de remise relevée par le livreur)
  if (o.status === 'delivered' && o.delivered_at) return `${dayWord(o.delivered_at)} à ${hour(o.delivered_at)}${o.delivery_courier ? ` par ${o.delivery_courier.name}` : ''}${o.received_by_name ? ` · reçue par ${o.received_by_name}` : ''}`.replace(/^./, (c) => c.toUpperCase())
  if (o.status === 'out_for_delivery' && o.delivery_courier) return `Livreur : ${o.delivery_courier.name}`
  if (['pickup_assigned', 'pickup_in_progress'].includes(o.status) && o.pickup_courier) return `Livreur : ${o.pickup_courier.name}`
  return ''
})

// Livraison prévue un autre jour (date choisie, report ou journée fermée)
const plannedDay = computed(() => {
  const d = order.value.delivery.scheduled_date
  return d && !isFinal.value && order.value.status !== 'rescheduled' && d > today() ? longDay(d) : null
})

// Le livreur à joindre : celui de la livraison, sinon celui du ramassage, tant que la course est en cours
const courier = computed(() => (isFinal.value ? null : order.value.delivery_courier || order.value.pickup_courier || null))

// Ce qui revient au client : encaissé − livraison − expédition − autres frais
const collected = computed(() => order.value.amounts.collected_amount)
const expensesTotal = computed(() => (order.value.expenses || []).filter((e) => !e.cancelled_at).reduce((sum, e) => sum + e.amount, 0))
const shippingFee = computed(() => (order.value.is_shipping ? (order.value.shipping.fee ?? order.value.shipping.fee_estimate ?? 0) : 0))
const net = computed(() => (collected.value ?? order.value.amounts.cod_amount) - order.value.amounts.total_fees - shippingFee.value - expensesTotal.value)
const showNet = computed(() => order.value.status === 'delivered' || !isFinal.value)
const trackingUrl = computed(() => `${siteOrigin()}/suivi/${order.value.tracking_key || order.value.tracking_code}`)
const beforePickup = computed(() => BEFORE_PICKUP.includes(order.value?.status))
const canEdit = computed(() => canEditOrder(order.value, auth))

// Décision prise par le client (report sans livreur reparti) : encore modifiable
const canChangeDecision = computed(() => !!order.value.decision_editable)

function openReschedule() {
  resetDate()
  reschedule.note = ''
  loadDeliveryDay()
  sheet.value = 'reschedule'
}

const whatsappShare = computed(() => {
  const o = order.value
  const text = `Bonjour, votre commande ${auth.user?.merchant?.business_name || ''} sera livrée bientôt.\nSuivi : ${siteOrigin()}/suivi/${o.tracking_key || o.tracking_code}\nCode de livraison à donner au livreur : ${o.delivery_code}`
  return `https://wa.me/${o.recipient.phone.replace(/\D/g, '')}?text=${encodeURIComponent(text)}`
})

// Note du livreur par le client (course terminée)
const myRating = ref(null)
const rater = useCourierRating()
async function loadRating() {
  if (!['delivered', 'returned'].includes(order.value?.status)) return
  myRating.value = (await http.get(`/orders/${order.value.id}/rating`).catch(() => null))?.data.data ?? null
}
async function saveRating(payload) {
  if (await rater.save(`/orders/${order.value.id}/rating`, payload)) {
    toasts.success('Merci pour votre note !')
    await loadRating()
  }
}
async function setPreference(kind) {
  const result = await rater.prefer(myRating.value.courier.id, kind)
  if (result !== undefined) myRating.value.preference = result
}

async function load() {
  try {
    order.value = (await http.get(`/orders/${route.params.id}`)).data.data
    loadRating()
    // « Reporter » depuis la liste des courses : le report s'ouvre directement
    if (route.query.action === 'reporter' && order.value.needs_decision && !sheet.value) openReschedule()
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
}

// Colis pas ramassé à sa date : nouvelle date (aujourd'hui, ou au plus tard dans 14 jours)
const localIso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
const todayIso = localIso(new Date())
const maxRescheduleDate = computed(() => order.value?.reschedule?.max_date || localIso(new Date(Date.now() + 14 * 86400000)))
const newDate = ref('')
function openNewDate() {
  newDate.value = ''
  sheet.value = 'new-date'
}
const setNewDate = (day) => run(() => http.post(`/orders/${order.value.id}/reschedule-date`, { date: day }),
  `Nouvelle date enregistrée : ${new Date(`${day}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })}.`)

async function run(action, success) {
  busy.value = true
  try {
    const { data } = await action()
    if (data?.data?.id) order.value = data.data
    else await load()
    sheet.value = null
    noteText.value = ''
    toasts.success(success)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function approve(ok) {
  const reason = ok ? null : (await promptDialog('Pourquoi refuser cette demande ? (facultatif)'))
  if (reason === null && !ok) return
  run(() => http.post(`/orders/${order.value.id}/approval`, { approve: ok, reason: reason || null }), ok ? 'Course validée.' : 'Demande refusée.')
}

const doReschedule = () => run(() => http.post(`/orders/${order.value.id}/status`, {
  status: 'rescheduled', rescheduled_to: reschedule.delivery_scheduled_date, note: reschedule.note || undefined,
}), 'Relivraison prévue.')
const doReturn = () => run(() => http.post(`/orders/${order.value.id}/return-request`, { note: noteText.value || undefined }), 'Retour demandé.')
const cancelCode = ref(null)
const doCancel = () => run(() => http.post(`/orders/${order.value.id}/status`, { status: 'cancelled', cancel_reason_code: cancelCode.value, cancel_reason: noteText.value || undefined }), 'Course annulée.')
const doNote = () => run(() => http.post(`/orders/${order.value.id}/notes`, { note: noteText.value }), 'Message envoyé.')

function openEdit(thenRedeliver = false) {
  relivrer.value = thenRedeliver === true
  sheet.value = 'edit'
}

async function doRenew() {
  busy.value = true
  try {
    const { data } = await http.post(`/orders/${order.value.id}/renew`, { date: renewDate.value || null, note: noteText.value || null })
    sheet.value = null
    noteText.value = ''
    toasts.success(`Course reconduite : ${data.data.tracking_code}`)
    router.push(`/marchand/courses/${data.data.id}`)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

function editSaved(updated) {
  order.value = updated
  sheet.value = null
  toasts.success('Course modifiée.')
  // Adresse corrigée : reste à choisir le jour de la nouvelle livraison
  if (relivrer.value && order.value.needs_decision) openReschedule()
  relivrer.value = false
}

async function copy(text) {
  try {
    await navigator.clipboard.writeText(text)
    toasts.success('Copié.')
  } catch {
    toasts.push(text)
  }
}

watch(orderChanges, () => {
  if (lastOrderChange.value?.order?.id === order.value?.id) load()
})
onMounted(load)
watch(() => route.params.id, (id) => { if (id) { order.value = null; load() } })
</script>
