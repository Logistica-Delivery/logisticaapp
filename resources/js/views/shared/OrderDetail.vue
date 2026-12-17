<template>
  <div v-if="order" class="space-y-4 max-w-6xl mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <button class="btn-secondary" @click="router.back()">← Retour</button>
      <h1 class="text-xl font-bold font-mono">{{ order.tracking_code }}</h1>
      <StatusBadge :status="order.status" :label="order.status_label" />
      <span v-if="order.activity" :class="['text-xs rounded-full px-2 py-0.5 font-medium', activityBadge(order.activity)]">{{ order.activity_label }}</span>
      <!-- Délai interne (équipe) : échéance, risque, dépassement -->
      <span v-if="order.internal_due_at" :class="['text-xs rounded-full px-2 py-0.5 font-medium', order.internal_late ? 'bg-red-100 text-red-700' : order.internal_risk ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600']">
        <Icone :nom="order.internal_late ? 'rappel' : order.internal_risk ? 'alerte' : 'chrono'" taille="petite" class="inline align-[-0.15em]" /> {{ order.internal_late ? 'Délai interne dépassé' : order.internal_risk ? 'Risque de retard' : 'Délai interne' }} · {{ dateTime(order.internal_due_at) }}
      </span>
      <span v-if="order.return_requested && !['returned', 'return_assigned', 'returning'].includes(order.status)" class="text-xs rounded-full bg-rose-100 text-rose-700 px-2 py-0.5">{{ order.return_cause_label || 'Retour à organiser' }}</span>
      <!-- Demande d'un agent du client : elle attend l'accord de son chef de service -->
      <span v-if="order.approval?.awaiting" class="text-xs rounded-full bg-amber-100 text-amber-800 px-2 py-0.5" title="Ni validable ni assignable avant l'accord du client"><Icone nom="main" taille="petite" class="inline align-[-0.15em]" /> Attend le chef de service du client</span>
      <!-- Gardée aujourd'hui malgré l'heure limite (administrateur, dispatch) -->
      <span v-if="order.after_cutoff" class="text-xs rounded-full bg-amber-100 text-amber-800 px-2 py-0.5" title="Prévue aujourd'hui malgré l'heure limite ou la journée fermée"><Icone nom="heure" taille="petite" class="inline align-[-0.15em]" /> Après l'heure limite</span>
      <span v-if="order.follow_up" :class="['text-xs rounded-full px-2 py-0.5', order.follow_up.holds ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700']"><Icone :nom="order.follow_up.holds ? 'pause' : 'epingle'" taille="petite" class="inline align-[-0.15em]" /> {{ order.follow_up.label }}</span>
      <RouterLink v-if="order.renewed_from" :to="`/admin/courses/${order.renewed_from.id}`" class="text-xs rounded-full bg-blue-50 text-blue-700 px-2 py-0.5"><Icone nom="repeter" taille="petite" class="inline align-[-0.15em]" /> Reconduite de {{ order.renewed_from.tracking_code }}</RouterLink>
      <div class="ml-auto flex gap-2">
        <!-- Client sous contrat : prestation exceptionnelle sur la facture du mois -->
        <button v-if="canEdit" type="button" class="btn-secondary" @click="editing = true"><Icone nom="modifier" />Modifier</button>
        <button v-if="canSupplement" type="button" class="btn-secondary" @click="supplementOpen = true"><Icone nom="ajouter" />Supplément</button>
        <RouterLink :to="`/etiquette/${order.id}`" target="_blank" class="btn-secondary" :title="order.label?.printed_at ? `Imprimée le ${dateTime(order.label.printed_at)} (${order.label.print_count} fois)` : 'Étiquette pas encore imprimée'">
          <Icone nom="imprimer" />Étiquette <span :class="order.label?.printed_at ? 'text-emerald-700' : 'text-amber-700'"><Icone v-if="order.label?.printed_at" nom="valider" taille="petite" /><template v-else>·</template></span>
        </RouterLink>
      </div>
    </div>

    <!-- Pas ramassé à sa date : caché chez les livreurs jusqu'à la nouvelle date -->
    <RouterLink
      v-if="order.to_reschedule && isStaff" to="/admin/courses/en-retard?onglet=pas-ramassees"
      class="card flex items-center gap-3 border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 hover:bg-amber-100"
    >
      <Icone nom="retard" taille="grande" />
      <span class="flex-1">
        <b>À reporter</b> : pas ramassé à la date prévue, caché chez les livreurs.
        {{ order.reschedule ? `Nouvelle date demandée au client (jusqu'au ${order.reschedule.max_date.split('-').reverse().slice(0, 2).join('/')}).` : 'Demandez une nouvelle date ou choisissez-la.' }}
      </span>
      <span class="font-semibold underline">Ouvrir</span>
    </RouterLink>

    <div class="grid lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 space-y-4">
        <div class="grid sm:grid-cols-2 gap-4">
          <div v-if="order.from_warehouse" class="card p-4 text-sm space-y-1">
            <h2 class="flex items-center gap-1.5 font-semibold mb-2"><Icone nom="depot" />Départ de l'entrepôt · {{ order.pickup.hub_name }}</h2>
            <!-- Le client d'abord : c'est lui que l'équipe cherche en ouvrant la fiche -->
            <p v-if="order.merchant" class="font-semibold uppercase">{{ order.merchant.business_name }}</p>
            <p>{{ order.pickup.zone_name }} · {{ order.pickup.address || '—' }}</p>
            <p v-if="order.pickup.landmark" class="text-slate-600">Repère : {{ order.pickup.landmark }}</p>
            <p :class="order.prepared_at ? 'text-emerald-700' : 'text-amber-700'">
              {{ order.prepared_at ? `Préparée le ${dateTime(order.prepared_at)}` : 'À préparer : pas de ramassage chez le client' }}
            </p>
          </div>
          <div v-else class="card p-4 text-sm space-y-1">
            <h2 class="font-semibold mb-2">{{ isCollect(order.activity) ? 'Collecte' : 'Ramassage' }} · {{ order.pickup.zone_name }}</h2>
            <!-- Le client d'abord : c'est lui que l'équipe cherche en ouvrant la fiche -->
            <p v-if="order.merchant" class="font-semibold uppercase">{{ order.merchant.business_name }}</p>
            <p>{{ order.pickup.contact_name }} · <a :href="telLink(order.pickup.phone)" class="text-blue-600">{{ order.pickup.phone }}</a></p>
            <p>{{ order.pickup.address || '—' }}</p>
            <p v-if="order.pickup.landmark" class="text-slate-600">Repère : {{ order.pickup.landmark }}</p>
            <p v-if="order.pickup_courier" class="pt-1">{{ isCollect(order.activity) ? 'Livreur de la collecte' : 'Ramasseur' }} : <strong>{{ order.pickup_courier.name }}</strong></p>
          </div>
          <div class="card p-4 text-sm space-y-1">
            <h2 class="font-semibold mb-2">Livraison · {{ order.delivery.zone_name }}</h2>
            <p>{{ order.recipient.name || '—' }} · <a :href="telLink(order.recipient.phone)" class="text-blue-600">{{ order.recipient.phone }}</a></p>
            <p v-if="order.recipient.phone2">2e numéro : <a :href="telLink(order.recipient.phone2)" class="text-blue-600">{{ order.recipient.phone2 }}</a></p>
            <p>{{ order.delivery.address || '—' }}</p>
            <p v-if="order.delivery.landmark" class="text-slate-600">Repère : {{ order.delivery.landmark }}</p>
            <p v-if="order.delivery.scheduled_date">
              {{ order.status === 'delivered' ? 'Livrée le' : 'Date de livraison :' }} {{ date(order.delivery.scheduled_date) }}<strong v-if="order.delivery.time && order.status !== 'delivered'"> à {{ hour(order.delivery.time) }}</strong> {{ !order.delivery.time && order.delivery.time_slot && order.status !== 'delivered' ? `(${order.delivery.time_slot}h)` : '' }}
              <span v-if="order.delivery.first_date && order.delivery.first_date !== order.delivery.scheduled_date" class="block text-xs text-slate-600">Prévue d'abord le {{ date(order.delivery.first_date) }}</span>
            </p>
            <p v-if="order.delivery_courier" class="pt-1">Livreur : <strong>{{ order.delivery_courier.name }}</strong></p>
            <button v-if="canEdit" class="text-blue-600 text-xs underline pt-1" @click="editing = true">Modifier</button>
          </div>
        </div>

        <!-- Consignes du destinataire signalées par le livreur (heure, personne, lieu, repère) -->
        <div v-if="order.instructions?.length" class="rounded-lg bg-sky-50 ring-1 ring-sky-200 px-4 py-3 text-sm text-sky-900 space-y-0.5">
          <p class="font-semibold"><Icone nom="note" taille="petite" class="inline align-[-0.15em]" /> Consignes du destinataire</p>
          <p v-for="c in order.instructions" :key="c.id">{{ c.label }}<template v-if="c.note"> : <strong>{{ c.note }}</strong></template> <span class="text-sky-700">· {{ c.by }}, {{ dateTime(c.at) }}</span></p>
        </div>

        <!-- Report ou retour signalé par le livreur : à valider avant qu'il prenne effet -->
        <ProposalCard v-if="order.proposal" :order-id="order.id" :proposal="order.proposal" @updated="(o) => (order = o)" />

        <p v-if="order.status === 'lost'" class="rounded-lg bg-red-50 ring-1 ring-red-200 px-4 py-2 text-sm text-red-900">
          <Icone nom="alerte" taille="petite" class="inline align-[-0.15em]" /> Colis déclaré perdu le {{ dateTime(order.lost_at) }}<span v-if="order.lost_reason"> : {{ order.lost_reason }}</span>
        </p>

        <!-- Annulée ou refusée : par qui et pourquoi -->
        <div v-if="order.cancellation" class="rounded-lg bg-slate-50 ring-1 ring-slate-200 px-4 py-3 text-sm space-y-0.5">
          <p class="font-semibold">
            <Icone :nom="order.cancellation.rejected ? 'refus' : 'annulation'" taille="petite" class="inline align-[-0.15em]" /> {{ order.cancellation.rejected ? 'Refusée' : 'Annulée' }} le {{ dateTime(order.cancellation.cancelled_at) }}
            par {{ order.cancellation.by === 'merchant' ? `le client${order.cancellation.name ? ` (${order.cancellation.name})` : ''}` : (order.cancellation.name || 'l\'entreprise') + (order.cancellation.role ? ` (${order.cancellation.role})` : '') }}
          </p>
          <p v-if="order.cancellation.reason_label">Motif : {{ order.cancellation.reason_label }}</p>
          <p v-if="order.cancellation.note" class="text-slate-600">« {{ order.cancellation.note }} »</p>
        </div>

        <!-- Livrée hors connexion avec un code client incorrect -->
        <div v-if="order.delivery_code_unverified_at" class="rounded-lg bg-orange-50 ring-1 ring-orange-200 px-4 py-3 text-sm text-orange-900 space-y-2">
          <p><Icone nom="alerte" taille="petite" class="inline align-[-0.15em]" /> Livrée hors connexion avec un <strong>code client incorrect</strong> : vérifiez la livraison auprès du destinataire.</p>
          <button v-if="auth.can('orders.dispatch')" class="btn-secondary" @click="verifyDeliveryCode">Livraison vérifiée</button>
        </div>

        <!-- Garde du colis (personnel uniquement) -->
        <p v-if="order.held_by" class="rounded-lg bg-amber-50 ring-1 ring-amber-200 px-4 py-2 text-sm text-amber-900">
          <Icone nom="en-main" taille="petite" class="inline align-[-0.15em]" /> Colis chez <strong>{{ order.held_by.name }}</strong> depuis le {{ dateTime(order.held_by.since) }}
          <span v-if="['delivery_failed', 'rescheduled'].includes(order.status)"> · pas encore rendu au dépôt</span>
        </p>

        <div class="card p-4 text-sm grid sm:grid-cols-4 gap-3">
          <div v-if="!order.billed_monthly"><p class="text-slate-600">Articles</p><p class="font-semibold">{{ money(order.amounts.items_amount) }}</p></div>
          <div v-if="order.billing">
            <p class="text-slate-600">Facture du mois</p>
            <p class="font-semibold">{{ order.billing.basis === 'forfait' ? 'Forfait' : money(order.billing.amount) }}</p>
          </div>
          <div v-else>
            <p class="text-slate-600">Frais ({{ order.amounts.fee_payer === 'recipient' ? 'client' : 'marchand' }})</p>
            <p class="font-semibold">{{ money(order.amounts.total_fees) }}</p>
          </div>
          <template v-if="order.billed_monthly">
            <div><p class="text-slate-600">À encaisser</p><p class="font-semibold">Rien</p></div>
            <!-- Preuve de remise : nom relevé par le livreur ; signature et photo dans l'historique -->
            <div class="sm:col-span-2">
              <p class="text-slate-600">Reçu par</p>
              <p class="font-semibold">{{ order.received_by_name || (order.status === 'delivered' ? 'Non précisé' : '—') }}</p>
              <p v-if="order.proof" class="text-xs text-slate-600">Demandé au livreur : {{ proofLabel || 'rien' }}</p>
            </div>
          </template>
          <template v-else>
            <div><p class="text-slate-600">À encaisser</p><p class="font-semibold text-lg">{{ money(order.amounts.cod_amount) }}</p></div>
            <div><p class="text-slate-600">Encaissé</p><p class="font-semibold">{{ money(order.amounts.collected_amount) }}</p></div>
          </template>
          <div v-if="order.billing" class="sm:col-span-4 rounded bg-indigo-50 text-indigo-900 p-2">
            <Icone nom="contrat" taille="petite" class="inline align-[-0.15em]" /> {{ shipmentLabel(order.package) }}<template v-if="order.package.delivery_delay"> en {{ order.package.delivery_delay.replace('h', ' h') }}</template> ·
            {{ order.billing.label }} : sur la facture du mois du client.
            <span v-if="order.package.declared_value" class="block"><Icone nom="argent" taille="petite" class="inline align-[-0.15em]" /> Valeur déclarée : <strong>{{ money(order.package.declared_value) }}</strong></span>
            <!-- Distribution : chèques, plis et colis remis ensemble, une course par type -->
            <span v-if="group.length > 1" class="block">
              <Icone nom="course" taille="petite" class="inline align-[-0.15em]" /> Remis ensemble :
              <template v-for="(g, i) in group" :key="g.id"><template v-if="i">, </template><strong v-if="g.id === order.id">{{ shipmentLabel(g) }} (cette course)</strong><RouterLink v-else :to="`${auth.homeRoute}/courses/${g.id}`" class="underline">{{ shipmentLabel(g) }} · {{ g.tracking_code }} · {{ g.status_label }}</RouterLink></template>
            </span>
          </div>
          <div v-if="order.is_shipping" class="sm:col-span-4 rounded bg-indigo-50 text-indigo-900 p-2">
            <Icone nom="expedition" taille="petite" class="inline align-[-0.15em]" /> <strong>Expédition</strong> ·
            <template v-if="order.shipping.carrier">
              déposé chez {{ order.shipping.carrier }}<span v-if="order.shipping.reference"> (ticket {{ order.shipping.reference }})</span>,
              frais {{ money(order.shipping.fee) }} facturés au client
            </template>
            <template v-else>frais du transporteur facturés au client au réel<span v-if="order.shipping.fee_estimate"> (≈ {{ money(order.shipping.fee_estimate) }})</span></template>
          </div>
          <div v-if="order.delivery_code" class="sm:col-span-2">
            <p class="text-slate-600">Code de livraison (à transmettre au client)</p>
            <p class="font-mono text-lg tracking-widest">{{ order.delivery_code }}</p>
          </div>
          <div class="sm:col-span-2">
            <p class="text-slate-600">Colis</p>
            <p>{{ order.package.description || '—' }}<span v-if="order.package.is_express"> · Express</span><span v-if="order.package.is_fragile"> · Fragile</span><span v-if="order.package.weight_kg"> · {{ order.package.weight_kg }} kg</span></p>
            <p v-if="order.package.merchant_note" class="text-slate-600">Instruction : {{ order.package.merchant_note }}</p>
          </div>
          <!-- Décharge : signée par le destinataire, photographiée par le livreur, puis rendue au client -->
          <div v-if="order.package.requires_discharge" class="sm:col-span-2 rounded-lg bg-indigo-50 p-3 text-indigo-950">
            <p class="flex items-center gap-1.5 font-semibold"><Icone nom="decharge" taille="petite" />Décharge</p>
            <p v-if="order.package.discharge_note">Précision : {{ order.package.discharge_note }}</p>
            <p>{{ dischargeState }}</p>
          </div>
          <div><p class="text-slate-600">Tentatives</p><p>{{ order.attempts_count }} / {{ order.max_attempts }}</p></div>
        </div>

        <div v-if="order.items?.length" class="card p-4 text-sm">
          <h2 class="font-semibold mb-2">Articles</h2>
          <ul class="divide-y">
            <li v-for="item in order.items" :key="item.id" class="py-1.5 flex justify-between gap-2">
              <span>
                <strong>{{ item.quantity }} ×</strong> {{ item.label }}
                <span v-if="item.stock_state" :class="['ml-1 text-xs rounded-full px-2 py-0.5', STOCK_STATES[item.stock_state].class]">{{ STOCK_STATES[item.stock_state].label }}</span>
              </span>
              <span class="text-slate-600">{{ item.unit_price ? money(item.unit_price * item.quantity) : '' }}</span>
            </li>
          </ul>
        </div>

        <DepartmentTrace :order="order" />

        <!-- Notation du livreur (équipe) : notes de la course, note de l'équipe -->
        <OrderRatings v-if="isDispatcher && (order.delivery_courier || order.pickup_courier)" :order="order" />

        <div class="card p-4">
          <h2 class="font-semibold mb-3">Historique</h2>
          <OrderTimeline :events="order.events" />
        </div>
      </div>

      <!-- Actions -->
      <div class="space-y-4">
        <div v-if="isDispatcher && !isFinal" class="card p-4 space-y-3">
          <h2 class="font-semibold">Assigner</h2>
          <p v-if="order.merchant_decision" class="rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-900">
            <Icone nom="client" taille="petite" class="inline align-[-0.15em]" /> {{ order.merchant_decision.by || 'Le client' }} a décidé : {{ order.merchant_decision.kind === 'redeliver' ? `relivrer le ${date(order.merchant_decision.date)}` : 'faire revenir le colis' }}
          </p>
          <button v-if="order.needs_decision" class="btn-primary w-full" @click="deciding = true"><Icone nom="decider" />Décider de la suite</button>
          <button v-else-if="order.decision_editable" class="btn-secondary w-full" @click="deciding = true"><Icone nom="decider" />Modifier la décision</button>
          <button v-if="canDeclareLost" class="btn-secondary w-full text-red-700" @click="losing = true"><Icone nom="alerte" />Déclarer le colis perdu</button>
          <div class="flex gap-2 flex-wrap">
            <button v-if="order.status === 'pending'" class="btn-success" @click="quickMove('confirmed')">Valider</button>
            <button v-if="order.status === 'pending'" class="btn-secondary" @click="openStatus(['rejected'])">Refuser</button>
          </div>
          <!-- Livreurs actuels : retirables (erreur d'assignation, livreur indisponible) -->
          <div v-for="a in activeAssignments" :key="a.id" class="flex items-center justify-between gap-2 rounded bg-slate-50 px-3 py-2 text-sm">
            <span>{{ a.type_label }} : <strong>{{ a.courier_name }}</strong> <span class="text-slate-600">· {{ ASSIGNMENT_STATUS[a.status] }}</span></span>
            <button v-if="canUnassign(a)" class="text-red-700 font-medium whitespace-nowrap" @click="unassign(a)">Retirer</button>
          </div>
          <div v-for="type in assignableTypes" :key="type" class="space-y-1">
            <label class="label">{{ ASSIGNMENT_LABELS[type] }}</label>
            <div class="flex gap-2">
              <select v-model="assignment[type]" class="input">
                <option :value="null">Choisir un livreur…</option>
                <option v-for="c in sortedCouriers(type)" :key="c.id" :value="c.id">
                  {{ c.name }} · {{ c.active_assignments_count }} en cours{{ c.is_available ? '' : ' · indisponible' }}{{ servesZone(c, type) ? ' · ★ zone' : '' }}{{ madSuffix(c) }}
                </option>
              </select>
              <button class="btn-primary" :disabled="!assignment[type]" @click="assign(type)">OK</button>
            </div>
          </div>
          <button v-if="nextStatuses.length" class="btn-secondary w-full" @click="openStatus(nextStatuses)">Changer le statut…</button>
        </div>

        <!-- Motif de suivi de l'équipe (Réglages › Motifs) -->
        <OrderFollowUp v-if="canFollowUp" :order="order" @changed="(o) => (order = o)" />
        <OrderRenew v-if="canRenew" :key="order.id" :order="order" />

        <div v-if="warehouseActions.length" class="card p-4 space-y-2">
          <h2 class="font-semibold">Entrepôt</h2>
          <button v-if="warehouseActions.includes('prepare')" class="btn-success w-full" @click="quickMove('at_hub', 'Commande préparée.')"><Icone nom="course" />Commande préparée</button>
          <button v-if="warehouseActions.includes('restock')" class="btn-secondary w-full" @click="restock"><Icone nom="retour" />Remettre en stock</button>
        </div>

        <div v-if="isMerchant && !isFinal" class="card p-4 space-y-2">
          <h2 class="font-semibold">Actions</h2>
          <button v-if="BEFORE_PICKUP.includes(order.status)" class="btn-danger w-full" @click="openStatus(['cancelled'])">Annuler la course</button>
          <button v-if="order.status === 'delivery_failed'" class="btn-primary w-full" @click="openStatus(['rescheduled'])">Reporter la livraison</button>
          <button v-if="!BEFORE_PICKUP.includes(order.status) && !order.return_requested" class="btn-secondary w-full" @click="requestReturn">Demander le retour du colis</button>
        </div>

        <div class="card p-4 space-y-2">
          <h2 class="font-semibold">Ajouter une note</h2>
          <textarea v-model="note.text" rows="3" class="input" placeholder="Ex. : le client sera disponible après 17h" />
          <label v-if="isStaff" class="flex items-center gap-2 text-sm"><input v-model="note.internal" type="checkbox"> Note interne (invisible pour le client)</label>
          <button class="btn-primary w-full" :disabled="!note.text.trim()" @click="addNote">Envoyer</button>
        </div>

        <div v-if="isDispatcher && order.assignments?.length" class="card p-4 space-y-2">
          <h2 class="font-semibold">Consignes au livreur</h2>
          <CourierMessageThread :order-id="order.id" :messages="courierMessages" :composer="!isFinal" @sent="(m) => courierMessages.push(m)" />
        </div>

        <OrderExpenses v-if="isStaff" :order-id="order.id" :expenses="order.expenses || []" :can-add="canManageExpenses" @changed="load" />

        <OrderMessages v-if="isStaff" :order-id="order.id" :version="order.updated_at" />

        <div v-if="isStaff && order.assignments?.length" class="card p-4 text-sm">
          <h2 class="font-semibold mb-2">Missions</h2>
          <ul class="space-y-2">
            <li v-for="a in order.assignments" :key="a.id" class="flex justify-between gap-2">
              <span>{{ a.type_label }} · {{ a.courier_name }}</span>
              <span class="text-slate-600">{{ ASSIGNMENT_STATUS[a.status] }}</span>
            </li>
          </ul>
        </div>
      </div>
    </div>

    <Modal :open="statusModal.open" title="Changer le statut" @close="statusModal.open = false">
      <StatusChangeForm v-if="statusModal.open" :order="order" :choices="statusModal.choices" @done="statusDone" />
    </Modal>

    <OrderEditPanel :order="editing ? order : null" @close="editing = false" @saved="editSaved" @refreshed="order = $event" />

    <LostParcelDialog :open="losing" :order="order" :couriers="couriers" @close="losing = false" @declared="declaredLost" />
    <OrderDecision :open="deciding" :order="order" :couriers="couriers" @close="deciding = false" @decided="decided" />
    <SupplementsModal :open="supplementOpen" :merchant="order?.merchant" :activity="order?.activity" :order="order" @close="supplementOpen = false" />
  </div>
  <p v-else-if="error" class="text-red-600">{{ error }}</p>
  <p v-else class="text-slate-600">Chargement…</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import SearchSelect from '../../components/SearchSelect.vue'
import { madSuffix } from '../../utils/mad'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import StatusBadge from '../../components/StatusBadge.vue'
import OrderTimeline from '../../components/OrderTimeline.vue'
import ProposalCard from '../../components/ProposalCard.vue'
import Modal from '../../components/Modal.vue'
import OrderDecision from '../../components/OrderDecision.vue'
import LostParcelDialog from '../../components/LostParcelDialog.vue'
import OrderMessages from '../../components/OrderMessages.vue'
import OrderExpenses from '../../components/OrderExpenses.vue'
import StatusChangeForm from '../../components/StatusChangeForm.vue'
import CourierMessageThread from '../../components/CourierMessageThread.vue'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { orderChanges, lastOrderChange } from '../../composables/useRealtime'
import DepartmentTrace from '../../components/departments/DepartmentTrace.vue'
import { date, dateTime, hour, isCollect, money, shipmentLabel, telLink } from '../../utils/format'
import { activityBadge } from '../../utils/activities'
import SupplementsModal from '../../components/SupplementsModal.vue'
import OrderRatings from '../../components/OrderRatings.vue'
import OrderFollowUp from '../../components/OrderFollowUp.vue'
import OrderRenew from '../../components/OrderRenew.vue'
import OrderEditPanel from '../../components/orders/OrderEditPanel.vue'
import { canEditOrder } from '../../utils/orderEdit'
import { ASSIGNABLE, ASSIGNMENT_LABELS, BEFORE_PICKUP, FINAL, TRANSITIONS, isWarehouseStep } from '../../utils/workflow'
import { confirmDialog, promptDialog } from '../../composables/useDialog'

const STOCK_STATES = {
  reserved: { label: 'réservé', class: 'bg-amber-100 text-amber-800' },
  shipped: { label: 'sorti du stock', class: 'bg-emerald-100 text-emerald-800' },
  released: { label: 'remis en stock', class: 'bg-slate-100 text-slate-700' },
}

const ASSIGNMENT_STATUS = {
  assigned: 'Assignée', accepted: 'Acceptée', refused: 'Refusée', in_progress: 'En cours',
  completed: 'Terminée', failed: 'Échouée', cancelled: 'Annulée',
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toasts = useToastStore()

const order = ref(null)
const group = ref([])
const error = ref('')
const supplementOpen = ref(false)
const proofLabel = computed(() => {
  const p = order.value?.proof || {}
  return [p.proof_name && 'nom', p.proof_signature && 'signature', p.proof_photo && (p.receipt_label ? 'accusé de réception (photo)' : 'photo de la décharge')].filter(Boolean).join(', ')
})
const canSupplement = computed(() => !auth.user?.merchant_id && ['distribution', 'mad'].includes(order.value?.activity)
  && auth.can(['invoices.manage', 'rates.manage']))
const couriers = ref([])
// Colis perdu : administrateur (dispatch + caisse), colis ramassé et pas encore livré ou retourné
const losing = ref(false)
const canDeclareLost = computed(() => auth.can('orders.dispatch') && auth.can('finance.manage') && !BEFORE_PICKUP.includes(order.value?.status))
function declaredLost() {
  losing.value = false
  toasts.success('Colis déclaré perdu. Le client est prévenu.')
  load()
}

// Suite à donner à un colis non livré (relivrer, retourner, remettre en stock)
const deciding = ref(false)
function decided() {
  deciding.value = false
  toasts.success('Décision enregistrée.')
  load()
}
const assignment = reactive({ pickup: null, delivery: null, return: null })
const note = reactive({ text: '', internal: false })
const statusModal = reactive({ open: false, choices: [] })
const editing = ref(false)
const courierMessages = ref([])

const isMerchant = computed(() => !!auth.user?.merchant_id)
const isStaff = computed(() => !isMerchant.value)
const isDispatcher = computed(() => auth.can('orders.dispatch'))
const canManageExpenses = computed(() => auth.can('orders.dispatch') || auth.can('finance.manage'))
const isFinal = computed(() => FINAL.includes(order.value?.status))
// Décharge : où elle en est (à signer, signée chez le livreur, sur un bon, rendue au client)
const dischargeState = computed(() => {
  const p = order.value?.package
  if (!p?.requires_discharge) return ''
  if (p.discharge_returned_at) return `Décharge signée ${isStaff.value ? 'rendue au client' : 'rendue'} le ${dateTime(p.discharge_returned_at)}.`
  if (order.value.status !== 'delivered') return 'À faire signer par le destinataire : le livreur la photographie pour valider la livraison.'
  if (p.discharge_slip_id) return 'Signée et photographiée ; sur un bon de remise, en route vers le client.'
  return isStaff.value ? 'Signée et photographiée ; à rendre au client (Retours clients › Décharges à rendre).' : 'Signée et photographiée ; elle vous sera rapportée.'
})
const canFollowUp = computed(() => isStaff.value && !isFinal.value && auth.can(['orders.dispatch', 'orders.create']))
const canRenew = computed(() => auth.can('orders.create') && ['returned', 'cancelled', 'delivery_failed'].includes(order.value?.status))
const canEdit = computed(() => canEditOrder(order.value, auth))
const assignableTypes = computed(() => Object.keys(ASSIGNABLE).filter((type) => {
  if (!ASSIGNABLE[type].includes(order.value.status)) return false
  // Commande d'entrepôt : ni ramassage ni retour au client ; livraison une fois préparée
  if (order.value.from_warehouse && type !== 'delivery') return false
  if (order.value.from_warehouse && !order.value.prepared_at) return false
  // Le retour n'est proposé qu'après un incident ou sur demande
  if (type === 'return') return order.value.return_requested || ['delivery_failed', 'rescheduled', 'at_hub', 'return_assigned'].includes(order.value.status)
  if (type === 'delivery') return order.value.attempts_count < order.value.max_attempts
  return true
}))
const nextStatuses = computed(() => (TRANSITIONS[order.value.status] || [])
  .filter((s) => !(s === 'confirmed' && order.value.status === 'pending') && !isWarehouseStep(order.value.status, s))
  // Annuler une course de l'équipe : droit à part
  .filter((s) => s !== 'cancelled' || isMerchant.value || auth.can('orders.cancel')))
// Préparation et remise en stock (dispatch, agents de dépôt)
const warehouseActions = computed(() => {
  if (!order.value?.from_warehouse || isMerchant.value) return []
  const actions = []
  if (order.value.status === 'confirmed' && (auth.can('orders.dispatch') || auth.can('orders.update_status'))) actions.push('prepare')
  if (['at_hub', 'delivery_failed', 'rescheduled'].includes(order.value.status) && (auth.can('orders.dispatch') || auth.can('stock.manage'))) actions.push('restock')
  return actions
})

async function load() {
  try {
    const { data } = await http.get(`/orders/${route.params.id}`)
    order.value = data.data
    group.value = data.group || []
    if (isDispatcher.value) courierMessages.value = (await http.get(`/orders/${route.params.id}/courier-messages`)).data.data
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
}

function servesZone(courier, type) {
  const zoneId = type === 'pickup' ? order.value.pickup.zone_id : order.value.delivery.zone_id
  return courier.zones?.some((z) => z.id === zoneId || z.parent_id === zoneId)
}

// Livreurs de la zone et disponibles en premier, puis les moins chargés
function sortedCouriers(type) {
  return [...couriers.value].sort((a, b) => (servesZone(b, type) - servesZone(a, type))
    || (b.is_available - a.is_available)
    || (a.active_assignments_count - b.active_assignments_count))
}

const activeAssignments = computed(() => (order.value?.assignments || []).filter((a) => ['assigned', 'accepted', 'in_progress'].includes(a.status)))
// Livreur en route avec le colis (livraison, retour) : l'issue doit d'abord être enregistrée
const canUnassign = (a) => a.type === 'pickup' || !['out_for_delivery', 'returning'].includes(order.value.status)

async function unassign(a) {
  const reason = (await promptDialog(`Retirer ${a.courier_name} de ce ${a.type_label.toLowerCase()} ? Il sera prévenu.\nMotif (facultatif) :`, ''))
  if (reason === null) return
  try {
    const { data } = await http.post(`/orders/${order.value.id}/unassign`, { type: a.type, reason: reason.trim() || undefined })
    order.value = data.data
    toasts.success('Livreur retiré : la course attend un autre livreur.')
    loadCouriers()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function assign(type) {
  try {
    const { data } = await http.post(`/orders/${order.value.id}/assign`, { type, courier_id: assignment[type] })
    order.value = data.data
    assignment[type] = null
    toasts.success('Mission assignée.')
    loadCouriers()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function quickMove(status, message = null) {
  try {
    const { data } = await http.post(`/orders/${order.value.id}/status`, { status })
    order.value = data.data
    if (message) toasts.success(message)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function restock() {
  if (!(await confirmDialog('Le colis est-il bien revenu à l\'entrepôt ? Les articles redeviendront disponibles.'))) return
  await quickMove('returned', 'Articles remis en stock.')
}

function openStatus(choices) {
  statusModal.choices = choices
  statusModal.open = true
}

function statusDone(updated) {
  order.value = updated
  statusModal.open = false
  toasts.success('Statut mis à jour.')
}

async function addNote() {
  try {
    await http.post(`/orders/${order.value.id}/notes`, { note: note.text, visible_to_merchant: !note.internal })
    note.text = ''
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function verifyDeliveryCode() {
  const note = (await promptDialog('Comment la livraison a-t-elle été vérifiée ? (facultatif)'))
  if (note === null) return
  try {
    const { data } = await http.post(`/orders/${order.value.id}/verify-delivery-code`, { note: note || undefined })
    order.value = data.data
    toasts.success('Livraison vérifiée.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function requestReturn() {
  const reason = (await promptDialog('Raison du retour (facultatif) :'))
  if (reason === null) return
  try {
    const { data } = await http.post(`/orders/${order.value.id}/return-request`, { note: reason || undefined })
    order.value = data.data
    toasts.success('Demande de retour envoyée.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

function editSaved(updated) {
  order.value = updated
  editing.value = false
  toasts.success('Course modifiée.')
}

async function loadCouriers() {
  if (isDispatcher.value) couriers.value = (await http.get('/couriers')).data.data
}

watch(orderChanges, () => {
  if (lastOrderChange.value?.order?.id === order.value?.id) load()
})
watch(() => route.params.id, () => { order.value = null; load() })

onMounted(() => {
  load()
  loadCouriers()
})
</script>
