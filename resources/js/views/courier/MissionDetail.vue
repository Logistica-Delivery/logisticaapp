<template>
  <div v-if="mission" class="space-y-4 pb-36">
    <DispatchMessages :order-id="order.id" />

    <!-- Où aller -->
    <section class="m-card p-4 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold uppercase tracking-wide text-[var(--app-color)]">
          {{ mission.type_label }}
          <span v-if="billed" :class="['ml-1 rounded-full px-2 py-0.5 normal-case tracking-normal', order.activity === 'mad' ? 'bg-slate-100 text-slate-700' : 'bg-amber-50 text-amber-800']">{{ order.activity_label }}</span>
        </span>
        <StatusBadge :status="order.status" :label="order.status_label" />
      </div>
      <p v-if="mission.offline" class="rounded-xl bg-blue-50 text-blue-900 p-3 text-sm">
        <Icone nom="sablier" taille="petite" class="inline" /> Enregistré sur votre téléphone : envoi automatique au retour du réseau.
      </p>
      <p v-if="shipping" class="rounded-xl bg-blue-50 text-blue-900 p-3 font-medium">
        <Icone nom="expedition" taille="petite" class="inline" /> Expédition : déposez le colis à la gare ou chez le transporteur, payez l'envoi et gardez le ticket.
      </p>
      <p v-if="mission.gain" class="text-sm font-semibold text-emerald-700"><Icone nom="gain" taille="petite" class="inline" /> Votre gain prévu : + {{ money(mission.gain) }}</p>
      <p class="text-xl font-bold">{{ target.name }}</p>
      <p class="text-slate-700"><Icone nom="adresse" taille="petite" class="inline" /> {{ target.zone }}<span v-if="target.address"> · {{ target.address }}</span></p>
      <p v-if="target.landmark" class="text-slate-600">Repère : {{ target.landmark }}</p>
      <!-- Annuaire : position de l'adresse confirmée sur place (ou à enregistrer) -->
      <div v-if="canLocate" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 p-3 text-sm">
        <span v-if="order.destination?.has_location" class="text-emerald-700"><Icone nom="adresse" taille="petite" class="inline" /> Position confirmée{{ order.destination.located_at ? ` le ${date(order.destination.located_at)}` : '' }} : suivez l'itinéraire</span>
        <span v-else class="text-slate-600"><Icone nom="adresse" taille="petite" class="inline" /> Cette adresse n'a pas encore de position.</span>
        <button type="button" class="font-semibold text-[var(--app-color)]" :disabled="locating" @click="locateHere">{{ locating ? 'Position…' : 'Je suis sur place : enregistrer' }}</button>
      </div>
      <!-- Département du client : chez qui ramasser, à qui remettre -->
      <p v-if="targetDepartment" class="rounded-xl bg-slate-100 p-3 text-slate-800">
        <Icone nom="entreprise" taille="petite" class="inline" /> <strong>{{ targetDepartment.label }}</strong><template v-if="targetDepartment.location"> · {{ targetDepartment.location }}</template>
        <span v-if="targetDepartment.manager_name" class="block text-sm"><Icone nom="client" taille="petite" class="inline" /> {{ targetDepartment.manager_name }}</span>
        <span v-if="mission.type === 'pickup' && order.to_department" class="block text-sm">Courrier interne vers {{ order.to_department.label }}</span>
      </p>
      <p v-if="mission.type === 'delivery' && order.delivery.scheduled_date" class="text-sm text-slate-600">
        Prévue le {{ date(order.delivery.scheduled_date) }}<strong v-if="order.delivery.time" class="text-slate-900"> à {{ hour(order.delivery.time) }}</strong>
        {{ !order.delivery.time && order.delivery.time_slot ? `(${order.delivery.time_slot}h)` : '' }}
      </p>
      <!-- Report ou retour déjà signalé : en attente de l'agence ou du client -->
      <p v-if="order.proposal" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
        <Icone nom="sablier" taille="petite" class="inline" /> Envoyé, en attente de validation : <strong>{{ order.proposal.summary }}</strong> ({{ order.proposal.reason }})
      </p>
      <!-- Distribution, MAD : consignes permanentes de l'adresse (annuaire) -->
      <p v-if="mission.type === 'delivery' && order.destination?.instructions" class="rounded-xl bg-slate-100 p-3 text-sm text-slate-800 whitespace-pre-line"><Icone nom="annuaire" taille="petite" class="inline" /> {{ order.destination.instructions }}</p>
      <!-- Consignes du destinataire déjà signalées (heure, personne, lieu, repère) -->
      <div v-if="order.instructions?.length" class="rounded-xl bg-blue-50 p-3 text-sm text-blue-900 space-y-1">
        <p class="font-semibold"><Icone nom="note" taille="petite" class="inline" /> Consignes du destinataire</p>
        <p v-for="c in order.instructions" :key="c.id">{{ c.label }}<template v-if="c.note"> : <strong>{{ c.note }}</strong></template></p>
      </div>

      <ContactActions class="pt-2" :phone="target.phone" :maps-href="mapsLink(target.lat, target.lng, `${target.address || ''} ${target.zone}`)" />
      <a v-if="target.phone2" :href="telLink(target.phone2)" class="block text-center text-sm text-[var(--app-color)] font-medium pt-1"><Icone nom="appeler" taille="petite" class="inline" /> Autre numéro : {{ target.phone2 }}</a>
    </section>

    <!-- Argent et colis -->
    <section class="m-card p-4 space-y-2">
      <!-- Retour : on rapporte le colis, aucun encaissement -->
      <p v-if="mission.type === 'return'" class="rounded-xl bg-slate-50 p-3 font-semibold text-slate-700"><Icone nom="retourner" taille="petite" class="inline" /> Colis à rendre · rien à encaisser</p>
      <p v-else-if="billed && mission.type !== 'pickup'" class="rounded-xl bg-slate-50 p-3 text-slate-700">
        Rien à encaisser : course facturée au client chaque mois.
        <span v-if="proofList" class="block text-sm">À la remise : {{ proofList }}.</span>
      </p>
      <div v-else-if="mission.type !== 'pickup' && !(shipping && !order.amounts.cod_amount)" class="flex items-center justify-between">
        <span class="text-slate-600">À encaisser</span>
        <span class="text-3xl font-bold">{{ money(order.amounts.cod_amount) }}</span>
      </div>
      <p v-if="order.from_warehouse && mission.type === 'delivery' && ['delivery_assigned', 'at_hub'].includes(order.status)" class="rounded-xl bg-blue-50 p-3 text-blue-900">
        <Icone nom="depot" taille="petite" class="inline" /> À récupérer à l'entrepôt <strong>{{ order.pickup.hub_name }}</strong><span v-if="order.pickup.address"> · {{ order.pickup.address }}</span>
      </p>
      <ul v-if="order.items?.length" class="text-slate-700 space-y-0.5">
        <li v-for="item in order.items" :key="item.id"><Icone nom="course" taille="petite" class="inline" /> <strong>{{ item.quantity }} ×</strong> {{ item.label }}</li>
      </ul>
      <p v-else class="text-slate-700"><Icone nom="course" taille="petite" class="inline" /> {{ order.package.description || 'Colis' }}<strong v-if="severalShipments(order.package) || order.package.pli_kind" class="ml-1 rounded-full bg-amber-100 px-2 text-amber-900">{{ shipmentLabel(order.package) }}</strong></p>
      <div class="flex flex-wrap gap-2">
        <span v-if="order.package.requires_discharge" class="inline-flex items-center gap-1 rounded-full bg-indigo-100 text-indigo-800 text-sm font-semibold px-3 py-1"><Icone nom="decharge" taille="petite" />Décharge</span>
        <span v-if="order.package.is_fragile" class="inline-flex items-center gap-1 rounded-full bg-red-100 text-red-700 text-sm font-semibold px-3 py-1"><Icone nom="fragile" taille="petite" />Fragile</span>
        <span v-if="order.package.is_express" class="inline-flex items-center gap-1 rounded-full bg-amber-100 text-amber-800 text-sm font-semibold px-3 py-1"><Icone nom="rapide" taille="petite" />Express</span>
        <span v-if="order.attempts_count" class="rounded-full bg-slate-100 text-slate-700 text-sm px-3 py-1">Tentative {{ order.attempts_count + 1 }} / {{ order.max_attempts }}</span>
      </div>
      <!-- Décharge : prise chez le client au ramassage, signée par le destinataire, photographiée, rapportée au client -->
      <div v-if="order.package.requires_discharge && mission.type !== 'return'" class="flex gap-3 rounded-xl border-2 border-indigo-700 bg-indigo-50 p-3 text-indigo-950">
        <Icone nom="decharge" taille="grande" class="text-indigo-800" />
        <div>
          <p class="font-bold">{{ mission.type === 'pickup' ? 'Prenez la décharge auprès du client' : 'Décharge à faire signer et à rapporter' }}</p>
          <p class="text-sm">{{ mission.type === 'pickup' ? 'Le client vous remet une décharge avec l\'envoi : le destinataire la signera à la livraison.' : 'Faites signer la décharge par la personne qui reçoit, puis photographiez-la : la livraison ne peut pas être validée sans cette photo. Gardez la décharge signée : elle est rendue au client.' }}</p>
          <p v-if="order.package.discharge_note" class="mt-1 text-sm"><strong>Précision :</strong> {{ order.package.discharge_note }}</p>
        </div>
      </div>
      <p v-if="order.package.merchant_note" class="rounded-xl bg-amber-50 p-3 text-amber-900"><Icone nom="note" taille="petite" class="inline" /> {{ order.package.merchant_note }}</p>
      <!-- Étiquette pas encore imprimée par le client : à vérifier au ramassage -->
      <p v-if="mission.type === 'pickup' && order.label && !order.label.printed_at" class="rounded-xl bg-slate-100 p-3 text-slate-700"><Icone nom="etiquette" taille="petite" class="inline" /> Étiquette pas encore imprimée : vérifiez que le colis est bien identifié, sinon l'agence l'imprimera au dépôt.</p>
      <p class="text-[13px] font-medium tabular-nums text-slate-600">{{ order.tracking_code }}<span v-if="mission.type === 'pickup'"> · {{ order.merchant?.business_name }}</span></p>
    </section>

    <!-- Frais déclarés -->
    <section v-if="order.expenses?.length" class="m-card p-4 space-y-2">
      <h2 class="font-semibold">Mes frais sur cette course</h2>
      <div v-for="e in order.expenses" :key="e.id" class="flex justify-between gap-3 text-sm">
        <span class="text-slate-600">{{ e.description }}</span>
        <span class="font-semibold whitespace-nowrap">{{ money(e.amount) }}</span>
      </div>
      <p class="text-xs text-slate-600">Remboursés sur votre prochain versement à la caisse.</p>
    </section>

    <!-- Actions -->
    <div class="fixed bottom-16 inset-x-0 z-20 bg-white border-t pb-safe">
      <div class="mx-auto max-w-lg p-3 space-y-2">
        <template v-if="mission.status === 'assigned'">
          <div class="grid grid-cols-3 gap-2">
            <button class="m-btn-secondary" @click="sheet = 'refuse'">Refuser</button>
            <button class="m-btn-success col-span-2" :disabled="busy" @click="accept"><Icone nom="valider" />Accepter</button>
          </div>
        </template>
        <template v-else-if="active">
          <!-- Collecte : scan de l'étiquette (facultatif), pour être sûr de prendre le bon colis -->
          <button v-if="canScanLabel" type="button" :class="['m-btn-secondary', pickupCheck ? 'text-emerald-700' : '']" @click="openLabelScan">
            <Icone :nom="pickupCheck ? 'valider' : 'scanner'" />{{ pickupCheck ? (pickupCheck === 'scan' ? 'Étiquette scannée' : 'Code du colis vérifié') : 'Scanner l\'étiquette' }}
          </button>
          <button v-if="primary" :class="[primary.class, 'text-lg py-5']" :disabled="busy" @click="primary.action()"><Icone :nom="primary.icon" taille="grande" />{{ primary.label }}</button>
          <div class="grid grid-cols-3 gap-2">
            <!-- Note : un choix de la liste (consigne, report, échec, refus) ou une note libre -->
            <button class="m-btn-secondary flex-col gap-0.5 py-2.5 px-1 text-[13px]" @click="openIncident"><Icone nom="note" />Note</button>
            <button class="m-btn-secondary flex-col gap-0.5 py-2.5 px-1 text-[13px]" @click="openExpense"><Icone nom="frais" />Frais</button>
            <PhotoCapture class="m-btn-secondary flex-col gap-0.5 py-2.5 px-1 text-[13px]" @captured="uploadPhoto"><Icone nom="photo" />Photo</PhotoCapture>
          </div>
          <!-- Mission confiée d'office, pas encore commencée : le livreur peut la rendre -->
          <button v-if="mission.can_report_impediment" class="w-full text-center text-sm text-slate-600 underline py-1" @click="sheet = 'refuse'">
            Je ne peux pas faire cette mission
          </button>
        </template>
      </div>
    </div>

    <!-- Livraison réussie (ou dépôt à la gare pour une expédition) -->
    <BottomSheet :open="sheet === 'delivered'" :title="shipping ? 'Colis expédié' : 'Colis livré'" @close="sheet = null">
      <div class="space-y-4">
        <template v-if="shipping">
          <div>
            <label class="m-label" for="carrier">Compagnie ou gare</label>
            <input id="carrier" v-model="delivery.shipping_carrier" class="m-input" list="carriers" placeholder="Ex. : UTB Adjamé" autocomplete="off">
            <datalist id="carriers"><option v-for="c in recentCarriers" :key="c" :value="c" /></datalist>
          </div>
          <div>
            <label class="m-label" for="shipfee">Frais d'expédition payés</label>
            <div class="relative">
              <input id="shipfee" v-model.number="delivery.shipping_fee" type="number" min="0" inputmode="numeric" class="m-input text-2xl font-bold pr-12">
              <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 font-semibold">F</span>
            </div>
            <p class="text-sm text-slate-600 mt-1">Facturés au client et déduits de ce que vous versez à la caisse.</p>
          </div>
          <div>
            <label class="m-label" for="ticket">Numéro du ticket</label>
            <input id="ticket" v-model="delivery.shipping_reference" class="m-input" placeholder="Facultatif">
          </div>
          <PhotoCapture class="m-btn-secondary" scan="receipts" @captured="uploadPhoto($event, false)"><Icone nom="photo" />Photographier le ticket</PhotoCapture>
        </template>
        <!-- Annuaire : position de l'adresse enregistrée avec la livraison -->
        <label v-if="locateAsk" class="flex items-start gap-2 rounded-xl bg-slate-50 p-3 text-sm">
          <input v-model="delivery.locate" type="checkbox" class="mt-1 h-5 w-5" :disabled="locateRequired">
          <span><Icone nom="position" taille="petite" class="inline" /> Enregistrer ma position comme celle de cette adresse<span class="block text-xs text-slate-600">{{ locateRequired ? 'Obligatoire : l\'adresse n\'a pas encore de position.' : 'Le prochain livreur ira droit à la porte.' }}</span></span>
        </label>
        <!-- Distribution, MAD : pas d'encaissement, la preuve de remise demandée par les réglages -->
        <template v-if="billed">
          <div>
            <label class="m-label" for="received-by">Reçu par{{ order.proof?.proof_name ? ' *' : '' }}</label>
            <input id="received-by" v-model="delivery.received_by_name" class="m-input" maxlength="120" :placeholder="asksRole ? 'Nom' : 'Nom et fonction (ex. : Mme Bamba, secrétariat)'">
          </div>
          <div v-if="asksRole">
            <label class="m-label" for="received-role">Fonction{{ order.department_proof.received_role === 'required' ? ' *' : '' }}</label>
            <input id="received-role" v-model="delivery.received_by_role" class="m-input" maxlength="80" placeholder="Ex. : secrétaire de direction">
          </div>
          <!-- Signature : demandée par les réglages, ou ouverte par « + Faire signer » ('' : zone ouverte, rien de signé) -->
          <div v-if="order.proof?.proof_signature || delivery.signature !== null">
            <p class="m-label">Signature{{ order.proof?.proof_signature ? ' *' : '' }}</p>
            <SignaturePad v-model="delivery.signature" />
          </div>
          <button v-else type="button" class="text-sm font-medium text-[var(--app-color)]" @click="delivery.signature = ''">+ Faire signer</button>
          <PhotoCapture :class="['m-btn-secondary', order.proof?.proof_photo && !photoTaken ? 'ring-2 ring-amber-400' : '']" scan="delivery_proof" @captured="uploadPhoto">
            <Icone :nom="photoTaken ? 'valider' : 'photo'" />{{ photoTaken ? 'Photo envoyée (en reprendre une)' : `${order.proof?.discharge ? 'Photographier la décharge signée' : order.proof?.receipt_label ? 'Photographier l\'accusé signé et tamponné' : 'Photographier la décharge'}${order.proof?.proof_photo ? ' *' : ''}` }}
          </PhotoCapture>
        </template>
        <div v-else-if="!shipping || order.amounts.cod_amount > 0">
          <label class="m-label" for="collected">Montant encaissé</label>
          <div class="relative">
            <input id="collected" v-model.number="delivery.collected_amount" type="number" min="0" inputmode="numeric" class="m-input text-2xl font-bold pr-12">
            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 font-semibold">F</span>
          </div>
          <p v-if="delivery.collected_amount !== order.amounts.cod_amount" class="text-sm text-amber-700 mt-1">Attendu : {{ money(order.amounts.cod_amount) }}</p>
          <!-- Moins que prévu : l'agence est prévenue, une explication est obligatoire -->
          <textarea v-if="delivery.collected_amount < order.amounts.cod_amount" v-model="delivery.note" rows="2" class="m-input mt-2" placeholder="Pourquoi le client a payé moins ? (obligatoire)" />
        </div>
        <div v-if="!billed && delivery.collected_amount > 0">
          <p class="m-label">Le client a payé en</p>
          <ChoiceChips v-model="delivery.payment_method" :options="paymentOptions" :columns="2" label="Mode de paiement" />
        </div>
        <template v-if="!billed && delivery.collected_amount > 0 && delivery.payment_method !== 'cash'">
          <ChoiceChips
            v-model="delivery.received_by_company"
            :options="[
              { value: false, label: 'Sur mon téléphone', description: 'je le verserai à la caisse' },
              { value: true, label: 'Sur le compte de l\'agence', description: 'la caisse le vérifiera' },
            ]"
            label="Paiement reçu"
          />
          <input v-model="delivery.transaction_ref" class="m-input" :placeholder="delivery.received_by_company ? 'Référence de la transaction (obligatoire)' : 'Référence de la transaction (facultatif)'">
          <p v-if="delivery.received_by_company" class="text-xs text-slate-600">Tant que la caisse ne l'a pas retrouvé sur le relevé, ce montant reste à votre charge.</p>
        </template>
        <div v-if="auth.user?.company?.require_delivery_code && !shipping">
          <label class="m-label" for="code">Code donné par le client</label>
          <input id="code" v-model="delivery.delivery_code" class="m-input text-center text-3xl font-bold tracking-[0.5em]" inputmode="numeric" maxlength="4" autocomplete="one-time-code" placeholder="••••">
          <p v-if="offlineEnabled && !pwa.online" class="text-xs text-slate-600 mt-1">Hors connexion : le code sera vérifié au retour du réseau. S'il est faux, l'agence vérifiera la livraison auprès du client.</p>
        </div>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-success text-lg py-5" :disabled="busy" @click="confirmDelivered"><Icone nom="valider" />{{ shipping ? 'Confirmer l\'expédition' : 'Confirmer la livraison' }}</button>
      </div>
    </BottomSheet>

    <!-- Problème -->
    <!-- Département du client : qui remet la course -->
    <BottomSheet :open="sheet === 'handover'" title="Colis récupéré" @close="sheet = null">
      <div class="space-y-4">
        <HandoverFields :model="handover" :proof="order.department_proof || {}" :department="order.department" />
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-success" :disabled="busy" @click="confirmHandover"><Icone nom="valider" />Valider le ramassage</button>
      </div>
    </BottomSheet>

    <BottomSheet :open="sheet === 'incident'" title="Note" @close="sheet = null">
      <div class="space-y-4">
        <template v-if="!freeNote">
          <ReasonPicker v-model="incident.reason" :reasons="reportReasons" />
          <p v-if="!canReportIncident" class="text-xs text-slate-600">{{ stage === 'pickup' ? 'Problème au ramassage : une fois parti chercher le colis.' : 'Destinataire absent, adresse introuvable… : une fois parti livrer. Report et refus du destinataire : tout de suite.' }}</p>
          <button v-if="!incident.reason" type="button" class="text-sm font-medium text-[var(--app-color)]" @click="freeNote = true"><Icone nom="modifier" taille="petite" class="inline" /> Autre chose : écrire une note</button>
        </template>
        <template v-else>
          <button type="button" class="text-sm font-medium text-[var(--app-color)]" @click="freeNote = false">← Choisir dans la liste</button>
          <textarea v-model="noteText" rows="3" class="m-input" placeholder="Ex. : le portail est fermé, j'attends le gardien" aria-label="Note pour l'agence et le client" />
          <p class="text-xs text-slate-600">Note pour l'agence et le client. Elle ne change rien à la course.</p>
          <button class="m-btn-primary" :disabled="busy || !noteText.trim()" @click="sendNote()">Envoyer</button>
        </template>
        <template v-if="!freeNote && selectedReason">
        <div v-if="selectedReason?.requires_date">
          <p class="m-label">Nouvelle date demandée par le destinataire</p>
          <ChoiceChips v-model="incident.when" :options="dateOptions" :columns="3" label="Date" />
          <input v-if="incident.when === 'other'" v-model="incident.date" type="date" :min="today()" class="m-input mt-2" aria-label="Date">
        </div>
        <!-- Heure : obligatoire pour « heure précise », facultative pour un rappel ou un report -->
        <div v-if="selectedReason.asks || selectedReason.requires_date">
          <label class="m-label" for="incident-time">{{ selectedReason.asks === 'delivery_time' ? 'Heure de livraison demandée *' : selectedReason.asks === 'time' ? 'Vers quelle heure ? (facultatif)' : 'Heure, si le destinataire la donne' }}</label>
          <input id="incident-time" v-model="incident.time" type="time" class="m-input" step="300">
        </div>
        <textarea v-model="incident.note" rows="2" class="m-input" :placeholder="notePlaceholder" :aria-label="selectedReason.note_hint || 'Précision'" />
        <!-- Photo demandée par le motif (ex. bureau fermé) -->
        <PhotoCapture v-if="selectedReason && selectedReason.photo !== 'off'" :class="['m-btn-secondary', selectedReason.photo === 'required' && !incidentPhoto ? 'ring-2 ring-amber-400' : '']" @captured="uploadIncidentPhoto">
          <Icone :nom="incidentPhoto ? 'valider' : 'photo'" />{{ incidentPhoto ? 'Photo envoyée' : `Prendre une photo${selectedReason.photo === 'required' ? ' *' : ' (conseillée)'}` }}
        </PhotoCapture>
        <p v-if="selectedReason.effect === 'note'" class="text-xs text-slate-600">Information pour l'agence{{ selectedReason.visible_to_client ? ' et le client' : '' }} : la course continue.</p>
        <p v-else-if="reasonValidates(selectedReason)" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-900">
          <Icone nom="sablier" taille="petite" class="inline" /> {{ selectedReason.requires_date ? 'Le report' : 'Le retour' }} sera vérifié par l'agence ou le client avant d'être pris en compte.
        </p>
        <p v-else class="text-xs text-slate-600">L'agence et le client sont prévenus immédiatement.</p>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button :class="selectedReason.effect === 'note' ? 'm-btn-primary' : 'm-btn-danger'" :disabled="busy" @click="confirmIncident">Envoyer</button>
        </template>
      </div>
    </BottomSheet>

    <!-- Frais payés pour la course -->
    <BottomSheet :open="sheet === 'expense'" title="J'ai payé des frais" @close="sheet = null">
      <div class="space-y-4">
        <ChoiceChips v-model="expense.type" :options="expenseOptions" :columns="2" label="Type de frais" />
        <input v-model="expense.label" class="m-input" :placeholder="expense.type === 'other' ? 'Précisez (obligatoire)' : 'Précision (facultatif) : ex. taxi Adjamé → Cocody'">
        <div>
          <label class="m-label" for="expense-amount">Montant payé</label>
          <div class="relative">
            <input id="expense-amount" v-model.number="expense.amount" type="number" min="1" inputmode="numeric" class="m-input text-2xl font-bold pr-12">
            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 font-semibold">F</span>
          </div>
        </div>
        <p class="text-sm text-slate-600">Payé de votre poche ou avec une avance de la caisse : le montant est déduit de votre prochain versement et facturé au client.</p>
        <PhotoCapture class="m-btn-secondary" scan="receipts" @captured="uploadPhoto($event, false)"><Icone nom="photo" />Photographier le reçu</PhotoCapture>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-primary" :disabled="busy || !expense.type || !(expense.amount > 0)" @click="saveExpense">Enregistrer les frais</button>
      </div>
    </BottomSheet>

    <!-- Refus de mission -->
    <BottomSheet :open="sheet === 'refuse'" :title="impediment ? 'Que se passe-t-il ?' : 'Pourquoi refusez-vous ?'" @close="sheet = null">
      <div class="space-y-4">
        <p v-if="impediment" class="text-sm text-slate-600">La mission passe à votre remplaçant ou revient à l'agence, qui est prévenue.</p>
        <ChoiceChips v-model="refusal" :options="refusalOptions" label="Raison" />
        <button class="m-btn-danger" :disabled="busy || !refusal" @click="refuse">{{ impediment ? 'Rendre la mission' : 'Refuser la mission' }}</button>
      </div>
    </BottomSheet>

    <!-- Scan de l'étiquette à la collecte -->
    <QrScanner :open="labelScan" title="Scanner l'étiquette du colis" :message="labelMessage" @code="onLabel($event, 'scan')" @close="labelScan = false">
      <form class="flex gap-2" @submit.prevent="typeLabel">
        <input v-model="labelCode" type="text" autocapitalize="characters" class="m-input flex-1 text-slate-900 uppercase" placeholder="Étiquette abîmée : code du colis" aria-label="Code du colis">
        <button class="rounded-xl bg-white/15 px-4 font-semibold" :disabled="!labelCode.trim()">OK</button>
      </form>
    </QrScanner>
  </div>
  <p v-else class="text-center text-slate-400 py-10">Chargement…</p>
</template>

<script setup>
import Icone from '../../components/ui/Icone.vue'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import StatusBadge from '../../components/StatusBadge.vue'
import DispatchMessages from '../../components/mobile/DispatchMessages.vue'
import BottomSheet from '../../components/mobile/BottomSheet.vue'
import ChoiceChips from '../../components/mobile/ChoiceChips.vue'
import ReasonPicker from '../../components/mobile/ReasonPicker.vue'
import { reasonsFor, reasonValidates } from '../../utils/reasons'
import ContactActions from '../../components/courier/ContactActions.vue'
import HandoverFields from '../../components/courier/HandoverFields.vue'
import { asksHandover, blankHandover, handoverPayload } from '../../utils/handover'
import SignaturePad from '../../components/mobile/SignaturePad.vue'
import { useAuthStore } from '../../stores/auth'
import { cachedGet } from '../../composables/useCachedApi'
import { useToastStore } from '../../stores/toasts'
import { currentPosition } from '../../composables/useGeolocation'
import { enqueue, isNetworkError, sendStatus, withPending } from '../../composables/useOfflineQueue'
import { photoQueue, sendOrderPhoto, syncPhotoQueue } from '../../composables/usePhotoQueue'
import PhotoCapture from '../../components/mobile/PhotoCapture.vue'
import QrScanner from '../../components/mobile/QrScanner.vue'
import { pwa } from '../../composables/usePwa'
import { date, DELIVERY_PAYMENT_METHODS, hour, mapsLink, money, PAYMENT_METHODS, severalShipments, shipmentLabel, telLink, today } from '../../utils/format'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toasts = useToastStore()

const mission = ref(null)
const order = computed(() => mission.value?.order)
const impediment = computed(() => mission.value?.status === 'accepted')
const reasons = ref([])
const busy = ref(false)
const sheet = ref(null)
const sheetError = ref('')
const noteText = ref('')
const refusal = ref(null)
const delivery = reactive({
  collected_amount: 0, payment_method: 'cash', received_by_company: false, transaction_ref: '', note: '', delivery_code: '',
  shipping_carrier: '', shipping_fee: 0, shipping_reference: '', locate: false,
})
const shipping = computed(() => order.value?.is_shipping && mission.value?.type === 'delivery')
// Distribution, MAD : rien à encaisser ; preuve de remise selon les réglages (entreprise ou contrat)
const billed = computed(() => !!order.value?.billed_monthly)
const proofList = computed(() => {
  const p = order.value?.proof || {}
  return [p.proof_name && 'nom de la personne', p.proof_signature && 'signature', p.proof_photo && (p.discharge ? 'photo de la décharge signée' : p.receipt_label ? 'photo de l\'accusé signé et tamponné' : 'photo de la décharge')].filter(Boolean).join(', ')
})
const photoTaken = ref(false)
const CARRIERS_KEY = 'recent_carriers'
const recentCarriers = ref(readCarriers())

function readCarriers() {
  try {
    return JSON.parse(localStorage.getItem(CARRIERS_KEY)) || []
  } catch {
    return []
  }
}
const incident = reactive({ reason: null, when: 'tomorrow', date: null, note: '', time: '' })
const expense = reactive({ type: 'transport', label: '', amount: null })
const expenseOptions = [
  { value: 'transport', label: 'Transport', icon: 'taxi' },
  { value: 'packaging', label: 'Emballage', icon: 'course' },
  { value: 'parking', label: 'Parking, péage', icon: 'parking' },
  { value: 'shipping', label: 'Gare', icon: 'expedition' },
  { value: 'other', label: 'Autre', icon: 'ajouter' },
]

const active = computed(() => ['accepted', 'in_progress'].includes(mission.value?.status))
// Mode hors connexion de l'entreprise : actions gardées sur le téléphone sans réseau
// Hors connexion : réglage du livreur (sa fiche), sinon celui de l'entreprise
const offlineEnabled = computed(() => auth.user?.courier?.can?.offline ?? !!auth.user?.company?.offline_courier_actions)
const canReportIncident = computed(() => ['pickup_assigned', 'pickup_in_progress', 'out_for_delivery'].includes(order.value?.status))

// Département du client : celui qui envoie (ramassage), celui qui reçoit (courrier interne)
const targetDepartment = computed(() => (mission.value.type === 'pickup' ? order.value.department : order.value.to_department))
const asksRole = computed(() => !!order.value?.department_proof && order.value.department_proof.received_role !== 'off')
const handover = reactive({ handed_by_name: '', handed_by_role: '', signature: null })
// Une fois signé, le message « Faites signer… » de l'essai précédent disparaît
watch(() => delivery.signature, (v) => { if (v && /signe/i.test(sheetError.value)) sheetError.value = '' })
watch(() => handover.signature, (v) => { if (v && /signe/i.test(sheetError.value)) sheetError.value = '' })
function openHandover() {
  Object.assign(handover, blankHandover(order.value))
  sheetError.value = ''
  sheet.value = 'handover'
}
async function confirmHandover() {
  busy.value = true
  sheetError.value = ''
  try {
    const result = await post('picked_up', handoverPayload(order.value, handover))
    sheet.value = null
    toasts.success(result.offline ? OFFLINE_SAVED : result.data.data.status_label)
    if (!result.offline) await load()
  } catch (e) {
    sheetError.value = e.isAxiosError || e.response ? apiErrorMessage(e) : e.message
  } finally {
    busy.value = false
  }
}

// Annuaire : enregistrer la position de l'adresse (destination de l'annuaire ou destinataire du carnet)
const locateSettings = computed(() => auth.user?.company?.destination_settings || {})
const canLocate = computed(() => mission.value?.type === 'delivery' && !!(order.value?.destination || order.value?.recipient?.id) && locateSettings.value.enabled !== false)
const locateRequired = computed(() => !!order.value?.destination && !order.value.destination.has_location && locateSettings.value.courier_locate === 'required')
const locateAsk = computed(() => canLocate.value && (locateSettings.value.courier_locate !== 'free' || locateRequired.value))
const locating = ref(false)
async function locateHere() {
  locating.value = true
  try {
    const pos = await currentPosition(10000, true)
    if (!pos) throw new Error('Position introuvable : activez la localisation du téléphone.')
    const { data } = await http.post(`/orders/${order.value.id}/locate`, pos)
    toasts.success(data.data.message)
    await load()
  } catch (e) {
    toasts.error(e.response ? apiErrorMessage(e) : e.message)
  } finally {
    locating.value = false
  }
}

// Coordonnées utiles selon le type de mission : marchand (ramassage) ou client (livraison, retour au client)
const target = computed(() => {
  const o = order.value
  const toMerchant = mission.value.type !== 'delivery'
  return toMerchant
    ? { name: o.merchant?.business_name || o.pickup.contact_name, phone: o.pickup.phone, phone2: null, zone: o.pickup.zone_name, address: o.pickup.address, landmark: o.pickup.landmark, lat: o.pickup.lat, lng: o.pickup.lng }
    : { name: o.recipient.name || 'Client', phone: o.recipient.phone, phone2: o.recipient.phone2, zone: o.delivery.zone_name, address: o.delivery.address, landmark: o.delivery.landmark, lat: o.delivery.lat, lng: o.delivery.lng }
})

// Prochaine étape selon le type de mission et l'avancement
const primary = computed(() => {
  const s = order.value.status
  const t = mission.value.type
  if (t === 'pickup' && s === 'pickup_assigned') return { icon: 'livrer', label: 'Je pars chercher le colis', class: 'm-btn-primary', action: () => move('pickup_in_progress') }
  if (t === 'pickup' && ['pickup_assigned', 'pickup_in_progress'].includes(s)) return { icon: 'valider', label: 'J\'ai récupéré le colis', class: 'm-btn bg-action text-white', action: () => (asksHandover(order.value) ? openHandover() : move('picked_up')) }
  if (t === 'delivery' && ['delivery_assigned', 'picked_up', 'at_hub', 'delivery_failed', 'rescheduled'].includes(s)) return { icon: shipping.value ? 'expedition' : 'livrer', label: shipping.value ? 'Je pars à la gare' : 'Je pars livrer', class: 'm-btn-primary', action: () => move('out_for_delivery') }
  if (t === 'delivery' && s === 'out_for_delivery') return { icon: 'valider', label: shipping.value ? 'Colis expédié' : 'Colis livré', class: 'm-btn bg-action text-white', action: openDelivered }
  if (t === 'return' && s === 'return_assigned') return { icon: 'retourner', label: 'Je rapporte le colis', class: 'm-btn-primary', action: () => move('returning') }
  // Remise confirmée par le client (réglage de l'entreprise) : QR code à lui faire scanner
  // (colis sur un bon de retour compris : une seule remise pour tous les colis du client)
  if (t === 'return' && ['return_assigned', 'returning'].includes(s) && auth.user?.company?.return_confirmation && order.value.merchant?.id) {
    return { icon: 'valider', label: 'Remettre au client', class: 'm-btn bg-action text-white', action: () => router.push(`/livreur/remise/${order.value.merchant.id}`) }
  }
  // Sans confirmation demandée : colis d'un bon de retour remis avec la signature, depuis l'écran du bon
  if (t === 'return' && ['return_assigned', 'returning'].includes(s) && order.value.return_slip_id) {
    return { icon: 'valider', label: 'Remettre au client (bon de retour)', class: 'm-btn bg-action text-white', action: () => router.push(`/livreur/retours/${order.value.return_slip_id}`) }
  }
  if (t === 'return' && ['return_assigned', 'returning'].includes(s)) return { icon: 'valider', label: 'Colis rendu au client', class: 'm-btn bg-action text-white', action: () => move('returned') }
  return null
})

const stage = computed(() => (mission.value?.type === 'pickup' ? 'pickup' : 'delivery'))
// Motifs de l'étape et de l'activité de la course (distribution, MAD : les leurs)
const stageReasons = computed(() => reasonsFor(reasons.value, stage.value, order.value?.activity))
// Note : consignes du destinataire toujours ; report et refus (à valider) dès que la livraison est confiée ;
// échecs une fois parti (ramassage ou livraison)
const reportReasons = computed(() => stageReasons.value.filter((r) => r.effect === 'note' || canReportIncident.value
  || (mission.value?.type === 'delivery' && reasonValidates(r))))
const notePlaceholder = computed(() => {
  const r = selectedReason.value
  if (r?.note_hint) return `${r.note_hint}${r.requires_note ? ' (obligatoire)' : ' (facultatif)'}`
  return r?.requires_note ? 'Précisez ce qui se passe (obligatoire)' : 'Précisez (facultatif) : ex. téléphone éteint, 3 appels'
})
const freeNote = ref(false)
const incidentPhoto = ref(false)
const selectedReason = computed(() => reasons.value.find((r) => r.id === incident.reason))

const paymentOptions = DELIVERY_PAYMENT_METHODS.map((m) => ({
  value: m,
  label: PAYMENT_METHODS[m],
  icon: m === 'cash' ? 'argent' : 'mobile',
}))
const refusalOptions = [
  { value: 'Moto en panne', label: 'Moto en panne', icon: 'atelier' },
  { value: 'Trop loin de ma position', label: 'Trop loin de ma position', icon: 'adresse' },
  { value: 'Trop de missions en cours', label: 'Trop de missions en cours', icon: 'course' },
  { value: 'Pas disponible', label: 'Pas disponible', icon: 'pause' },
]
const dayOffset = (n) => {
  const d = new Date(Date.now() + n * 86400000)
  d.setMinutes(d.getMinutes() - d.getTimezoneOffset())
  return d.toISOString().slice(0, 10)
}
const dateOptions = [
  { value: 'tomorrow', label: 'Demain' },
  { value: 'after', label: 'Après-demain' },
  { value: 'other', label: 'Autre' },
]

async function load() {
  let data
  try {
    ;({ data } = await cachedGet('/courier/missions'))
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    return
  }
  mission.value = withPending(data.data).find((m) => m.id === Number(route.params.id)) ?? null
  // Mission terminée ou retirée : retour à la liste
  if (!mission.value) router.replace('/livreur')
}

// Scan de l'étiquette à la collecte (facultatif)
const canScanLabel = computed(() => mission.value?.type === 'pickup' && order.value?.status === 'pickup_in_progress')
const pickupCheck = ref(null)
const labelScan = ref(false)
const labelMessage = ref(null)
const labelCode = ref('')
function openLabelScan() {
  labelMessage.value = null
  labelScan.value = true
}
function onLabel(code, method) {
  if ([order.value.tracking_code, order.value.tracking_key].some((c) => c?.toUpperCase() === code)) {
    pickupCheck.value = method
    labelScan.value = false
    toasts.success('C\'est bien ce colis.')
    return
  }
  labelMessage.value = { ok: false, text: `Ce n'est pas le bon colis : celui-ci est ${order.value.tracking_code}.`, at: Date.now() }
}
function typeLabel() {
  onLabel(labelCode.value.trim().toUpperCase(), 'code')
  labelCode.value = ''
}

async function post(status, extra = {}) {
  // Photos gardées après une coupure : envoyées d'abord, le serveur vérifie la preuve demandée
  if (photoQueue.count && navigator.onLine) await syncPhotoQueue()
  const position = await currentPosition()
  // Colis reconnu par le scan de son étiquette ou par son code : noté dans le journal
  const check = status === 'picked_up' && pickupCheck.value ? { pickup_check: pickupCheck.value } : {}
  const result = await sendStatus(order.value, { status, ...extra, ...check, ...(position || {}) }, offlineEnabled.value)
  if (result.offline) mission.value = withPending([mission.value])[0]
  return result
}

function keep(kind, payload) {
  enqueue({ kind, order_id: order.value.id, tracking_code: order.value.tracking_code, payload })
  return { offline: true }
}

const OFFLINE_SAVED = 'Enregistré sur le téléphone : envoi automatique au retour du réseau.'

async function move(status) {
  busy.value = true
  try {
    const result = await post(status)
    toasts.success(result.offline ? OFFLINE_SAVED : result.data.data.status_label)
    if (!result.offline) await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

function openDelivered() {
  Object.assign(delivery, {
    collected_amount: billed.value ? 0 : order.value.amounts.cod_amount, payment_method: 'cash', received_by_company: false, transaction_ref: '', note: '', delivery_code: '',
    received_by_name: '', received_by_role: '', signature: order.value.proof?.proof_signature ? '' : null,
    // Proposé coché quand l'adresse n'a pas encore de position
    locate: locateRequired.value || (locateAsk.value && !order.value.destination?.has_location),
    shipping_carrier: recentCarriers.value[0] || '', shipping_fee: order.value.shipping?.fee_estimate ?? 0, shipping_reference: '',
  })
  sheetError.value = ''
  sheet.value = 'delivered'
}

async function confirmDelivered() {
  busy.value = true
  sheetError.value = ''
  try {
    const extra = { collected_amount: delivery.collected_amount }
    if (delivery.note?.trim()) extra.note = delivery.note.trim()
    if (delivery.collected_amount > 0) {
      extra.payment_method = delivery.payment_method
      if (delivery.payment_method !== 'cash') {
        extra.received_by_company = delivery.received_by_company
        if (delivery.transaction_ref) extra.transaction_ref = delivery.transaction_ref
      }
    }
    if (delivery.delivery_code) extra.delivery_code = delivery.delivery_code
    if (locateAsk.value && delivery.locate) {
      const pos = await currentPosition(10000, true)
      if (!pos && locateRequired.value) throw new Error('Position introuvable : activez la localisation du téléphone.')
      if (pos) Object.assign(extra, { locate: true, ...pos })
    }
    if (billed.value) {
      const p = order.value.proof || {}
      if (p.proof_name && !delivery.received_by_name.trim()) throw new Error('Indiquez le nom de la personne qui a reçu la course.')
      if (p.proof_signature && !delivery.signature) throw new Error('Faites signer la personne qui reçoit la course.')
      if (p.proof_photo && !photoTaken.value) throw new Error(p.discharge ? 'Prenez une photo de la décharge signée avant de valider.' : p.receipt_label ? 'Prenez une photo de l\'accusé de réception signé et tamponné avant de valider.' : 'Prenez une photo de la décharge avant de valider.')
      if (asksRole.value && order.value.department_proof.received_role === 'required' && !delivery.received_by_role.trim()) throw new Error('Indiquez la fonction de la personne qui a reçu la course.')
      if (delivery.received_by_name.trim()) extra.received_by_name = delivery.received_by_name.trim()
      if (delivery.received_by_role?.trim()) extra.received_by_role = delivery.received_by_role.trim()
      if (delivery.signature) extra.signature = delivery.signature
    }
    if (shipping.value) {
      Object.assign(extra, {
        shipping_carrier: delivery.shipping_carrier.trim(),
        shipping_fee: delivery.shipping_fee ?? 0,
        shipping_reference: delivery.shipping_reference || undefined,
      })
    }
    const result = await post('delivered', extra)
    if (shipping.value) rememberCarrier(delivery.shipping_carrier.trim())
    sheet.value = null
    toasts.success(result.offline ? OFFLINE_SAVED : (shipping.value ? 'Expédition enregistrée. Bravo !' : 'Livraison enregistrée. Bravo !'))
    if (!result.offline) await load()
  } catch (e) {
    sheetError.value = e.isAxiosError || e.response ? apiErrorMessage(e) : e.message
  } finally {
    busy.value = false
  }
}

// Les compagnies déjà utilisées sont proposées en premier
function rememberCarrier(name) {
  recentCarriers.value = [name, ...recentCarriers.value.filter((c) => c !== name)].slice(0, 5)
  try {
    localStorage.setItem(CARRIERS_KEY, JSON.stringify(recentCarriers.value))
  } catch {
    // Stockage indisponible : pas de suggestions
  }
}

function openExpense() {
  Object.assign(expense, { type: 'transport', label: '', amount: null })
  sheetError.value = ''
  sheet.value = 'expense'
}

async function saveExpense() {
  busy.value = true
  sheetError.value = ''
  try {
    await http.post(`/orders/${order.value.id}/expenses`, { type: expense.type, label: expense.label || undefined, amount: expense.amount })
    sheet.value = null
    toasts.success('Frais enregistrés : ils seront déduits de votre versement.')
    await load()
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

function openIncident() {
  Object.assign(incident, { reason: null, when: 'tomorrow', date: null, note: '', time: '' })
  incidentPhoto.value = false
  freeNote.value = false
  noteText.value = ''
  sheetError.value = ''
  sheet.value = 'incident'
}

async function confirmIncident() {
  busy.value = true
  sheetError.value = ''
  try {
    if (selectedReason.value?.requires_note && !incident.note.trim()) throw new Error(selectedReason.value.note_hint ? `${selectedReason.value.note_hint} : à préciser.` : 'Précisez ce qui se passe dans la note.')
    if (selectedReason.value?.asks === 'delivery_time' && !incident.time) throw new Error('Indiquez l\'heure demandée par le destinataire.')
    // Consigne du destinataire : une note avec l'événement choisi (et l'heure), la course continue
    if (selectedReason.value?.effect === 'note') {
      busy.value = false
      await sendNote({ incident_reason_id: incident.reason, note: incident.note.trim() || undefined, time: incident.time || undefined })
      if (!sheet.value) await load()
      return
    }
    // Ramassage : retour à « Validée » ; livraison : échec (ou report daté selon le motif)
    const status = stage.value === 'pickup' ? 'confirmed' : 'delivery_failed'
    if (selectedReason.value?.photo === 'required' && !incidentPhoto.value) throw new Error('Prenez une photo avant d\'envoyer.')
    const extra = { incident_reason_id: incident.reason, note: incident.note || undefined }
    if (selectedReason.value?.requires_date) {
      extra.rescheduled_to = { tomorrow: dayOffset(1), after: dayOffset(2), other: incident.date }[incident.when]
      if (incident.time) extra.delivery_time = incident.time
    }
    const result = await post(status, extra)
    sheet.value = null
    const validated = reasonValidates(selectedReason.value)
    toasts.success(result.offline ? OFFLINE_SAVED : (validated ? 'Envoyé : à valider par l\'agence ou le client.' : 'Problème signalé à l\'agence et au client.'))
    if (!result.offline) await load()
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

async function accept() {
  busy.value = true
  try {
    await http.post(`/courier/assignments/${mission.value.id}/accept`)
    await load()
  } finally {
    busy.value = false
  }
}

async function refuse() {
  busy.value = true
  try {
    await http.post(`/courier/assignments/${mission.value.id}/refuse`, { reason: refusal.value })
    toasts.push(impediment.value ? 'Mission rendue : l\'agence est prévenue.' : 'Mission refusée.')
    router.replace('/livreur')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

// Note libre (texte) ou événement « information » de la liste (fields : incident_reason_id, note)
async function sendNote(fields = null) {
  busy.value = true
  try {
    const position = await currentPosition()
    const payload = { ...(fields || { note: noteText.value }), ...(position || {}) }
    let offline = offlineEnabled.value && !navigator.onLine
    if (!offline) {
      try {
        await http.post(`/orders/${order.value.id}/notes`, payload)
      } catch (e) {
        if (!offlineEnabled.value || !isNetworkError(e)) throw e
        offline = true
      }
    }
    if (offline) keep('note', payload)
    noteText.value = ''
    sheet.value = null
    toasts.success(offline ? OFFLINE_SAVED : (fields ? 'Information envoyée.' : 'Note envoyée.'))
  } catch (e) {
    if (fields) sheetError.value = apiErrorMessage(e)
    else toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function uploadIncidentPhoto(photo) {
  try {
    await sendOrderPhoto(order.value, photo, { type: 'photo_incident' }, offlineEnabled.value)
    incidentPhoto.value = true
  } catch (err) {
    sheetError.value = apiErrorMessage(err)
  }
}

// Photo de la course ; proof : c'est la preuve de remise demandée (accusé, décharge), pas un ticket ou un reçu
async function uploadPhoto(photo, proof = true) {
  try {
    const result = await sendOrderPhoto(order.value, photo, { type: mission.value.type === 'pickup' ? 'photo_pickup' : 'photo_delivery' }, offlineEnabled.value)
    if (proof && mission.value.type !== 'pickup') photoTaken.value = true
    toasts.success(result.offline ? 'Photo gardée : elle partira au retour du réseau.' : 'Photo envoyée.')
  } catch (err) {
    toasts.error(apiErrorMessage(err))
  }
}

// Actions hors connexion envoyées : état du serveur rechargé
const reloadAfterSync = () => load()
window.addEventListener('offline-synced', reloadAfterSync)
onBeforeUnmount(() => window.removeEventListener('offline-synced', reloadAfterSync))

onMounted(async () => {
  await load()
  reasons.value = (await cachedGet('/incident-reasons').catch(() => ({ data: { data: [] } }))).data.data
})
</script>
