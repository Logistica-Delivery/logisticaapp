<template>
  <!-- Même déroulé que l'application client (Nouvelle course), avec ce que l'équipe a en plus -->
  <form ref="formEl" class="flex flex-col gap-6 lg:flex-row lg:items-start" @submit.prevent="submit()" @keydown.ctrl.enter.prevent="submit()">
    <div class="min-w-0 flex-1 space-y-5">
      <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ error }}</div>

      <!-- Client et activité -->
      <section v-if="!isMerchant || activityChoices.length > 1" class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone :nom="isMerchant ? 'course' : 'marchand'" /></span>{{ isMerchant ? 'Pour quelle activité ?' : 'Pour quel client ?' }}</h3>
        <div v-if="!isMerchant">
          <label class="label" for="merchant">Client <span class="text-red-600">*</span></label>
          <SearchSelect
            id="merchant" v-model="form.merchant_id" placeholder="Nom ou téléphone du client…" :allow-empty="false" :empty-value="null" required
            :options="merchants.map((m) => ({ value: m.id, label: m.business_name, search: m.phone }))"
          />
          <p v-if="errors.merchant_id" class="field-error">{{ errors.merchant_id[0] }}</p>
        </div>
        <!-- Client à plusieurs activités : la course en choisit une (facturation, suivi et équipes à part) -->
        <div v-if="activityChoices.length > 1">
          <p v-if="!isMerchant" class="label">Pour quelle activité ? <span class="text-red-600">*</span></p>
          <ChoiceCards v-model="form.activity" :options="activityCards" :columns="activityCards.length === 2 ? 2 : 3" label="Activité de la course" />
          <p v-if="errors.activity" class="field-error">{{ errors.activity[0] }}</p>
        </div>
        <p v-if="billed && billingPlan" class="flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-succes">
          <Icone nom="contrat" taille="petite" class="mt-0.5 shrink-0" />
          <span>
            {{ billingPlan.lot_name || billingPlan.formula_label }} en cours : rien à encaisser, la course passe sur la facture du mois.
            <template v-if="billingPlan.couriers?.length"><br>Confiée à {{ billingPlan.couriers.length > 1 ? 'ses livreurs attitrés' : 'son livreur attitré' }} : {{ billingPlan.couriers.map((c) => c.name).join(', ') }} (aux jours et horaires de la mise à disposition).</template>
          </span>
        </p>
        <!-- Distribution, MAD sans contrat ni lot en cours : la course ne peut pas être facturée -->
        <p v-else-if="billed && client" class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          {{ client.business_name }} n'a pas de {{ form.activity === 'mad' ? 'contrat MAD' : 'contrat ni de lot de distribution' }} en cours :
          créez-le d'abord dans <RouterLink :to="{ path: '/admin/contrats', query: { activity: form.activity } }" class="font-semibold underline">Contrats</RouterLink>.
        </p>
      </section>

      <!-- Client à départements (distribution, MAD) : qui envoie, vers qui -->
      <DepartmentFields v-if="billed && departments.all.value.length" :form="form" :all="departments.all.value" :senders="departments.senders.value" :settings="departments.settings.value" :scope="departments.scope.value" :errors="errors" v-model:kind="recipientKind" />

      <!-- Message WhatsApp collé : e-commerce seulement (pas la distribution ni la MAD) -->
      <PasteMessage v-if="!internalMail && !billed" :merchant-id="merchantId" @parsed="applyParsed" />

      <!-- 1. Le destinataire -->
      <section v-if="!internalMail" class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="client" /></span>Le destinataire</h3>
        <!-- Annuaire des destinations (distribution, MAD) : la fiche se remplit toute seule -->
        <DestinationSearch
          v-if="directory" :selected="destination" :merchant-id="merchantId"
          @pick="pickDestination" @clear="destination = null; clearDestination(form)" @use-phone="(p) => (form.recipient_phone = p)"
        />
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="label" for="phone">Téléphone <span class="text-red-600">*</span> <span v-if="parsed.recipient_phone" class="check">à vérifier</span></label>
            <input
              id="phone" v-model="form.recipient_phone" :class="['input min-h-11 text-base', mark('recipient_phone')]" required inputmode="tel"
              placeholder="07 00 00 00 00" autocomplete="off" @input="touched('recipient_phone'); searchRecipients()" @blur="checkDuplicates"
            >
            <p v-if="errors.recipient_phone" class="field-error">{{ errors.recipient_phone[0] }}</p>
          </div>
          <div>
            <label class="label" for="name">Nom <span class="font-normal text-texte-secondaire">(facultatif)</span> <span v-if="parsed.recipient_name" class="check">à vérifier</span></label>
            <input id="name" v-model="form.recipient_name" :class="['input min-h-11 text-base', mark('recipient_name')]" placeholder="Ex. : Jean Kouadio" @input="touched('recipient_name')">
          </div>
        </div>
        <!-- Destinataire déjà enregistré chez ce client : nom et adresse en un clic -->
        <div v-for="r in suggestions" :key="r.id" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm">
          <Icone nom="client" class="shrink-0 text-succes" />
          <span class="min-w-0 flex-1">
            <strong>{{ r.name || 'Sans nom' }}</strong> · {{ localPhone(r.phone) }}
            <span class="block truncate text-texte-secondaire">
              {{ r.deliveries_count ? `Déjà livré ${r.deliveries_count} fois` : 'Déjà enregistré' }}<template v-if="zoneLabel(r.zone_id)"> · {{ zoneLabel(r.zone_id) }}</template>
            </span>
            <span v-if="r.failed_count" class="block text-critique">{{ r.failed_count }} livraison(s) échouée(s)</span>
          </span>
          <button type="button" class="btn-primary min-h-9 px-3" @click="pickRecipient(r)">Utiliser</button>
        </div>
        <div v-if="duplicates.length" class="flex gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          <Icone nom="alerte" taille="petite" class="mt-0.5 shrink-0" />
          <span>
            Déjà {{ duplicates.length }} course(s) pour ce destinataire chez ce client ces dernières 24 h :
            <RouterLink v-for="d in duplicates" :key="d.id" :to="`${auth.homeRoute}/courses/${d.id}`" target="_blank" class="ml-1 underline">
              {{ d.tracking_code }} ({{ d.status_label }}, {{ d.delivery_zone_name }}, {{ money(d.cod_amount) }})
            </RouterLink>
          </span>
        </div>
      </section>
      <p v-else class="card p-5 text-sm text-texte-secondaire">Courrier interne : la course va {{ form.to_headquarters ? 'au siège, à l\'adresse et au contact du client.' : 'à l\'adresse et au responsable du département destinataire.' }}</p>

      <!-- 2. Où livrer -->
      <section v-if="!internalMail" class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="adresse" /></span>Où livrer</h3>
        <div>
          <p v-if="parsed.delivery_zone_id" class="mb-1 text-sm"><span class="check">Lieu de livraison à vérifier</span></p>
          <CommuneQuartier
            id="zone" v-model="form.delivery_zone_id" :zones="zones" required commune-label="Commune ou ville de livraison"
            :input-class="['input', mark('delivery_zone_id')]" @update:model-value="touched('delivery_zone_id')" @added="(z) => zones.push(z)"
          />
          <div v-if="zoneChoices.length > 1" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-texte-secondaire">D'après le message :</span>
            <button
              v-for="z in zoneChoices" :key="z.id" type="button"
              :class="['rounded-full px-3 py-1 ring-1', form.delivery_zone_id === z.id ? 'bg-texte text-white ring-texte' : 'bg-white ring-slate-300']"
              @click="form.delivery_zone_id = z.id"
            >
              {{ z.full_name }}
            </button>
          </div>
          <p v-if="errors.delivery_zone_id" class="field-error">{{ errors.delivery_zone_id[0] }}</p>
        </div>
        <div>
          <label class="label" for="address">Adresse et repère <span v-if="parsed.delivery_address" class="check">à vérifier</span></label>
          <input id="address" v-model="form.delivery_address" :class="['input', mark('delivery_address')]" placeholder="Ex. : Siporex, résidence Les Palmiers, face pharmacie" @input="touched('delivery_address')">
        </div>
      </section>

      <!-- 3. Distribution, MAD : l'envoi (rien à encaisser, facture du mois) -->
      <section v-if="billingPlan" class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="course" /></span>L'envoi</h3>
        <!-- Ce qui attend le livreur : preuve de remise (réglages) -->
        <p v-if="proofText" class="text-sm text-texte-secondaire">À la remise, le livreur relèvera : {{ proofText }}.</p>
        <!-- Lots ponctuels du client : la course en fait partie, ou relève du contrat du mois -->
        <div v-if="lots.length">
          <label class="label" for="lot">Lot</label>
          <select id="lot" v-model="form.billing_plan_id" class="input">
            <option v-if="contractPlan" :value="null">{{ contractPlan.formula_label }} (contrat du mois)</option>
            <option v-for="l in lots" :key="l.id" :value="l.id">{{ l.lot_name }} · {{ l.lot_quantity }} colis</option>
          </select>
          <p v-if="errors.billing_plan_id" class="field-error">{{ errors.billing_plan_id[0] }}</p>
        </div>
        <div>
          <p class="label">Type d'envoi <span class="font-normal text-texte-secondaire">(un ou plusieurs)</span></p>
          <div class="grid gap-2 sm:grid-cols-3" role="group" aria-label="Type d'envoi">
            <button
              v-for="t in SHIPMENT_TYPES" :key="t.value" type="button" :aria-pressed="shipmentTypes.includes(t.value)"
              :class="['min-h-16 rounded-xl px-4 py-2.5 text-left transition', shipmentTypes.includes(t.value) ? 'border-2 border-texte bg-slate-50' : 'border border-slate-300 bg-white hover:bg-slate-50']"
              @click="toggleType(t.value)"
            >
              <span class="flex items-center justify-between gap-2 font-semibold">{{ t.label }}<Icone v-if="shipmentTypes.includes(t.value)" nom="valider" taille="petite" /></span>
              <span class="block text-sm text-texte-secondaire">{{ t.hint }}</span>
            </button>
          </div>
          <!-- Plusieurs types remis ensemble : une seule course, avec le détail des envois -->
          <p v-if="shipmentTypes.length > 1" class="mt-2 flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-info">
            <Icone nom="info" taille="petite" class="shrink-0" />
            Une seule course, avec tous ces envois{{ form.activity === 'distribution' ? ' : chacun facturé selon son type' : '' }}.
          </p>
        </div>
        <!-- Plusieurs plis, chèques ou colis remis ensemble au même destinataire -->
        <div v-for="t in quantityTypes" :key="t" class="flex flex-wrap items-center justify-between gap-3">
          <label class="text-sm font-semibold" :for="`quantity-${t}`">Nombre de {{ { cheque: 'chèques', pli: 'plis', colis: 'colis' }[t] }}</label>
          <span class="flex items-center gap-2">
            <button type="button" class="btn-secondary w-10 px-0 text-lg" aria-label="Un de moins" :disabled="quantities[t] <= 1" @click="quantities[t] = Math.max(1, quantities[t] - 1)">−</button>
            <input :id="`quantity-${t}`" v-model.number="quantities[t]" type="number" min="1" max="10000" inputmode="numeric" class="input w-20 text-center font-semibold tabular-nums">
            <button type="button" class="btn-secondary w-10 px-0 text-lg" aria-label="Un de plus" @click="quantities[t] = (quantities[t] || 1) + 1">+</button>
          </span>
        </div>
        <p v-if="errors.shipment_quantity || errors.shipment_contents" class="field-error">{{ (errors.shipment_quantity || errors.shipment_contents)[0] }}</p>
        <!-- Pli : ce que c'est (liste de Réglages › Courses, ou texte libre) -->
        <div v-if="shipmentTypes.includes('pli')">
          <label class="label" for="pli-kind">Ce pli est <span class="font-normal text-texte-secondaire">(facultatif)</span></label>
          <input id="pli-kind" v-model="form.pli_kind" list="pli-kinds" maxlength="60" class="input" placeholder="Facture, courrier…">
          <datalist id="pli-kinds"><option v-for="k in pliKinds" :key="k" :value="k" /></datalist>
          <p v-if="errors.pli_kind" class="field-error">{{ errors.pli_kind[0] }}</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="label" for="weight">{{ severalColis ? 'Poids total des colis' : 'Poids' }} <span class="font-normal text-texte-secondaire">(facultatif, kg)</span></label>
            <input id="weight" v-model.number="form.weight_kg" type="number" min="0" step="0.1" class="input" :placeholder="severalColis ? 'Au-delà de 5 kg au total : supplément' : 'Au-delà de 5 kg : supplément'">
            <p v-if="severalColis" class="mt-1 text-xs text-texte-secondaire">Les colis sont facturés comme un seul, sur leur poids total.</p>
            <p v-if="errors.weight_kg" class="field-error">{{ errors.weight_kg[0] }}</p>
          </div>
          <div>
            <label class="label" for="delay">Délai de livraison</label>
            <select v-if="!billingPlan.has_forfait" id="delay" v-model="form.delivery_delay" class="input">
              <option value="24h">24 h</option>
              <option value="48h">48 h</option>
              <option value="72h">72 h</option>
            </select>
            <p v-else class="py-2">{{ billingPlan.delivery_delay.replace('h', ' h') }} (délai du contrat)</p>
            <p v-if="errors.delivery_delay" class="field-error">{{ errors.delivery_delay[0] }}</p>
          </div>
        </div>
        <!-- Colis : ce qu'il contient et sa valeur (en cas de perte ou de dommage) -->
        <div v-if="shipmentTypes.includes('colis')" class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-2">
          <div>
            <label class="label" for="desc-colis">Contenu du colis</label>
            <input id="desc-colis" v-model="form.description" class="input" maxlength="1000" placeholder="Ex. : dossiers, 2 classeurs">
          </div>
          <div>
            <label class="label" for="declared">Valeur du colis (F CFA)</label>
            <input id="declared" v-model.number="form.declared_value" type="number" min="0" step="1000" inputmode="numeric" class="input" placeholder="Facultatif">
            <p class="mt-1 text-sm text-texte-secondaire">Sert en cas de perte ou de dommage.</p>
            <p v-if="errors.declared_value" class="field-error">{{ errors.declared_value[0] }}</p>
          </div>
        </div>
        <div>
          <p class="label">Options</p>
          <div class="grid gap-2 sm:grid-cols-2">
            <label :class="['flex cursor-pointer items-start gap-2 rounded-lg p-2.5 text-sm', form.is_express ? 'border-2 border-red-600 bg-red-50' : 'border border-bordure-champ']">
              <input v-model="form.is_express" type="checkbox" class="mt-1">
              <span><b class="flex items-center gap-1"><Icone nom="rapide" taille="petite" />Express</b><span class="text-texte-secondaire">Livré en priorité, supplément selon le contrat</span></span>
            </label>
            <label :class="['flex cursor-pointer items-start gap-2 rounded-lg p-2.5 text-sm', form.is_fragile ? 'border-2 border-red-600 bg-red-50' : 'border border-bordure-champ']">
              <input v-model="form.is_fragile" type="checkbox" class="mt-1">
              <span><b class="flex items-center gap-1"><Icone nom="fragile" taille="petite" />Fragile</b><span class="text-texte-secondaire">Signalé au livreur et sur l'étiquette</span></span>
            </label>
            <!-- Décharge : fournie par le client au ramassage, signée par le destinataire, photographiée, rendue au client -->
            <label :class="['flex cursor-pointer items-start gap-2 rounded-lg p-2.5 text-sm sm:col-span-2', form.requires_discharge ? 'border-2 border-indigo-700 bg-indigo-50' : 'border border-bordure-champ']">
              <input v-model="form.requires_discharge" type="checkbox" class="mt-1">
              <span><b class="flex items-center gap-1"><Icone nom="decharge" taille="petite" />Décharge</b><span class="text-texte-secondaire">Le client remet la décharge au livreur au ramassage ; le destinataire la signe, le livreur la photographie pour valider la livraison puis la rapporte au client.</span></span>
            </label>
          </div>
          <div v-if="form.requires_discharge" class="mt-2 rounded-lg bg-indigo-50 p-3">
            <label class="label" for="discharge-note">Précision sur la décharge (facultatif)</label>
            <input id="discharge-note" v-model="form.discharge_note" maxlength="255" class="input" placeholder="Ex. : décharge en 2 exemplaires, un reste au destinataire">
            <p class="mt-1 text-sm text-texte-secondaire">Montrée au livreur avec le rappel de la décharge.</p>
            <p v-if="errors.discharge_note" class="field-error">{{ errors.discharge_note[0] }}</p>
          </div>
        </div>
      </section>

      <!-- 3. E-commerce : l'argent (et les articles du stock) -->
      <section v-else-if="!billed" class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="argent" /></span>L'argent</h3>
        <div v-if="products.length || hubs.length" class="space-y-3 rounded-xl border border-bordure bg-slate-50 p-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-semibold">Articles <span class="font-normal text-texte-secondaire">(facultatif)</span></p>
            <select v-model="form.pickup_hub_id" class="input w-auto" aria-label="D'où part le colis">
              <option :value="null">Chez le client (ramassage)</option>
              <option v-for="h in hubs" :key="h.id" :value="h.id">{{ h.name }} (préparée à l'entrepôt)</option>
            </select>
          </div>
          <p v-if="form.pickup_hub_id" class="rounded-lg border border-blue-200 bg-blue-50 p-2 text-sm text-info">
            La commande sera préparée à l'entrepôt puis livrée : pas de ramassage chez le client.
          </p>
          <div v-for="(item, i) in items" :key="i" class="grid grid-cols-[1fr_5rem_7rem_auto] items-center gap-2">
            <select v-if="item.product_id !== undefined" v-model="item.product_id" class="input" :aria-label="`Produit ${i + 1}`" @change="pickProduct(item)">
              <option :value="null" disabled>Choisir un produit…</option>
              <option v-for="p in products" :key="p.id" :value="p.id" :disabled="availableAt(p) <= 0">
                {{ p.name }}{{ p.sku ? ` (${p.sku})` : '' }} · {{ availableAt(p) }} dispo
              </option>
            </select>
            <input v-else v-model="item.label" class="input" placeholder="Article libre (hors stock)" :aria-label="`Article ${i + 1}`">
            <input v-model.number="item.quantity" type="number" min="1" class="input" :aria-label="`Quantité ${i + 1}`">
            <input v-model.number="item.unit_price" type="number" min="0" step="50" class="input" placeholder="Prix" :aria-label="`Prix unitaire ${i + 1}`">
            <button type="button" class="btn-secondary px-2" :aria-label="`Retirer l'article ${i + 1}`" @click="items.splice(i, 1)"><Icone nom="fermer" taille="petite" /></button>
          </div>
          <p v-if="errors.items || errors.pickup_hub_id" class="field-error">{{ (errors.items || errors.pickup_hub_id)[0] }}</p>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-secondary" :disabled="!products.length" @click="items.push({ product_id: null, quantity: 1, unit_price: 0 })">+ Produit du stock</button>
            <button v-if="!form.pickup_hub_id" type="button" class="btn-secondary" @click="items.push({ label: '', quantity: 1, unit_price: 0 })">+ Article libre</button>
          </div>
          <p v-if="items.length" class="text-sm text-texte-secondaire">Total des articles : <strong>{{ money(itemsTotal) }}</strong> (reporté dans le montant à encaisser, modifiable)</p>
        </div>
        <div>
          <label class="label" for="items">Montant à encaisser chez le destinataire <span v-if="parsed.items_amount" class="check">à vérifier</span></label>
          <div class="relative max-w-xs">
            <input id="items" v-model.number="form.items_amount" type="number" min="0" step="50" inputmode="numeric" :class="['input min-h-12 pr-10 text-2xl font-bold tabular-nums', mark('items_amount')]" @input="touched('items_amount')">
            <span class="absolute right-3 top-1/2 -translate-y-1/2 font-semibold text-texte-secondaire">F</span>
          </div>
          <p class="mt-1 text-sm text-texte-secondaire">Prix des articles, sans la livraison. 0 si le destinataire a déjà payé.</p>
        </div>
        <div id="fee-payer">
          <p class="label">Qui paie la livraison ? <span class="text-red-600">*</span> <span v-if="parsed.fee_payer" class="check">à vérifier</span></p>
          <ChoiceCards v-model="form.fee_payer" :options="payerCards" :columns="2" label="Payeur des frais" :invalid="!!errors.fee_payer" @update:model-value="touched('fee_payer')" />
          <p v-if="errors.fee_payer" class="field-error" role="alert">{{ errors.fee_payer[0] }}</p>
        </div>
      </section>

      <!-- 4. Quand livrer -->
      <section id="when-field" class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2.5 text-lg font-semibold"><span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100"><Icone nom="date" /></span><span>Quand livrer <span class="text-red-600">*</span></span></h3>
        <!-- Journée fermée : l'administrateur et le dispatch peuvent quand même livrer aujourd'hui, après confirmation -->
        <p v-if="forcible && !form.deliver_today_anyway" class="flex gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          <Icone nom="heure" taille="petite" class="mt-0.5 shrink-0" />
          <span><strong>{{ closedReason }}.</strong> Vous pouvez quand même prévoir la course aujourd'hui : une confirmation vous sera demandée.</span>
        </p>
        <ChoiceCards v-model="when" :options="dayCards" :columns="3" label="Jour de livraison" :invalid="!!errors.when" />
        <p v-if="form.deliver_today_anyway" class="flex gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          <Icone nom="alerte" taille="petite" class="mt-0.5 shrink-0" />
          <span>
            Course prévue <strong>aujourd'hui, après la fermeture</strong> : elle ne sera pas reportée à demain. Le dispatch la voit marquée « Après l'heure limite ».
            <button type="button" class="underline text-lien" @click="when = 'tomorrow'">Livrer demain plutôt</button>
          </span>
        </p>
        <p v-else-if="closed && !forcible" class="text-sm text-texte-secondaire"><Icone nom="jour-ferme" taille="petite" class="inline align-text-bottom" /> {{ closedReason }} : le ramassage peut quand même se faire aujourd'hui.</p>
        <div class="flex flex-wrap items-end gap-3">
          <div v-if="when === 'other'">
            <label class="label" for="date">Date</label>
            <input id="date" v-model="form.delivery_scheduled_date" type="date" :min="minDate" class="input w-auto">
          </div>
          <div>
            <label class="label" for="slot">Créneau</label>
            <select id="slot" v-model="form.delivery_time_slot" class="input w-auto">
              <option :value="null">Créneau indifférent</option>
              <option value="08-12">Matin (8 h-12 h)</option>
              <option value="12-16">Après-midi (12 h-16 h)</option>
              <option value="16-20">Soir (16 h-20 h)</option>
            </select>
          </div>
        </div>
        <p v-if="dateSummary" class="font-semibold">{{ dateSummary }}</p>
        <p v-if="errors.when" class="field-error" role="alert">{{ errors.when[0] }}</p>
        <p v-if="errors.delivery_scheduled_date" class="field-error">{{ errors.delivery_scheduled_date[0] }}</p>
      </section>

      <!-- Le reste, seulement si besoin -->
      <section class="card px-5 py-1">
        <button type="button" class="flex w-full items-center justify-between gap-3 py-3 text-left font-semibold" :aria-expanded="moreOpen" @click="moreOpen = !moreOpen">
          <span>{{ moreOpen ? '−' : '+' }} {{ billingPlan ? 'Message au livreur' : 'Contenu, express, message au livreur' }}, autre numéro, référence, {{ pickupWord(form.activity) }}…</span>
          <span v-if="!moreOpen && extrasSummary" class="truncate pl-2 text-sm font-normal text-texte-secondaire">{{ extrasSummary }}</span>
        </button>
        <div v-show="moreOpen" class="grid gap-3 pb-5 pt-1 sm:grid-cols-2">
          <!-- Client sous contrat : contenu, express et fragile sont dans « L'envoi » -->
          <template v-if="!billingPlan">
            <div class="sm:col-span-2">
              <label class="label" for="desc">Que contient le colis ? <span v-if="parsed.description" class="check">à vérifier</span></label>
              <input id="desc" v-model="form.description" :class="['input', mark('description')]" placeholder="Ex. : 2 robes, 1 sac" @input="touched('description')">
            </div>
            <label :class="['flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2.5 text-sm', form.is_express ? 'border-2 border-red-600 bg-red-50' : 'border border-bordure-champ']">
              <input v-model="form.is_express" type="checkbox"> <Icone nom="rapide" taille="petite" />Express
            </label>
            <label :class="['flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2.5 text-sm', form.is_fragile ? 'border-2 border-red-600 bg-red-50' : 'border border-bordure-champ']">
              <input v-model="form.is_fragile" type="checkbox"> <Icone nom="fragile" taille="petite" />Fragile
            </label>
          </template>
          <div class="sm:col-span-2">
            <label class="label" for="note">Message pour le livreur <span v-if="parsed.merchant_note" class="check">à vérifier</span></label>
            <textarea id="note" v-model="form.merchant_note" rows="2" :class="['input', mark('merchant_note')]" placeholder="Ex. : appeler avant d'arriver" @input="touched('merchant_note')" />
          </div>
          <div>
            <label class="label" for="phone2">Autre numéro du destinataire <span v-if="parsed.recipient_phone2" class="check">à vérifier</span></label>
            <input id="phone2" v-model="form.recipient_phone2" :class="['input', mark('recipient_phone2')]" inputmode="tel" placeholder="Si le premier ne répond pas" @input="touched('recipient_phone2')">
            <p v-if="errors.recipient_phone2" class="field-error">{{ errors.recipient_phone2[0] }}</p>
          </div>
          <div>
            <label class="label" for="ref">Référence du client</label>
            <input id="ref" v-model="form.merchant_reference" class="input" placeholder="N° de commande, de dossier…">
          </div>
          <!-- Lieu de ramassage, s'il diffère de l'adresse habituelle du client -->
          <template v-if="!form.pickup_hub_id">
            <p class="text-sm text-texte-secondaire sm:col-span-2">Lieu de {{ pickupWord(form.activity) }}, s'il diffère de l'adresse habituelle du client :</p>
            <div class="sm:col-span-2">
              <CommuneQuartier id="pzone" v-model="form.pickup_zone_id" :zones="zones" :commune-label="`Commune ou ville de ${pickupWord(form.activity)}`" @added="(z) => zones.push(z)" />
            </div>
            <div class="sm:col-span-2">
              <label class="label" for="paddress">Adresse de {{ pickupWord(form.activity) }}</label>
              <input id="paddress" v-model="form.pickup_address" class="input">
            </div>
          </template>
        </div>
      </section>
    </div>

    <!-- Récapitulatif, prix et enregistrement (la barre du bas de l'application client) -->
    <aside class="card sticky bottom-0 z-10 space-y-3 p-3 shadow-flottante lg:top-4 lg:bottom-auto lg:w-80 lg:shrink-0 lg:space-y-4 lg:p-5">
      <h3 class="hidden text-lg font-semibold lg:block">Récapitulatif</h3>
      <dl class="hidden grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-sm lg:grid">
        <dt class="text-texte-secondaire">Client</dt><dd class="font-semibold">{{ client?.business_name || '—' }}</dd>
        <template v-if="activityChoices.length > 1"><dt class="text-texte-secondaire">Activité</dt><dd>{{ activityLabel || '—' }}</dd></template>
        <dt class="text-texte-secondaire">Pour</dt><dd class="truncate">{{ recipientSummary || '—' }}</dd>
        <dt class="text-texte-secondaire">À</dt><dd>{{ zoneLabel(form.delivery_zone_id) || '—' }}</dd>
        <dt class="text-texte-secondaire">Quand</dt>
        <dd>
          {{ form.delivery_scheduled_date ? longDay(form.delivery_scheduled_date) : '—' }}
          <span v-if="form.deliver_today_anyway" class="mt-1 block w-fit rounded-full border border-amber-200 bg-amber-50 px-2 text-sm font-medium text-amber-800">après l'heure limite</span>
        </dd>
      </dl>
      <div class="space-y-1 text-sm lg:border-t lg:border-bordure lg:pt-3">
        <p v-if="quoteError" class="text-critique">{{ quoteError }}</p>
        <template v-else-if="quote?.billing">
          <!-- Plusieurs types d'envoi : une ligne par type, chacune avec sa règle -->
          <div v-for="l in quote.billing.lines || []" :key="l.type" class="flex justify-between gap-3">
            <span class="text-texte-secondaire">{{ contentLabel(l.type, l.quantity) }} · {{ l.label }}</span>
            <strong class="whitespace-nowrap tabular-nums">{{ l.basis === 'forfait' && !l.amount ? 'forfait' : money(l.amount) }}</strong>
          </div>
          <div v-if="!quote.billing.lines?.length" class="flex justify-between gap-3">
            <span class="text-texte-secondaire">{{ quote.billing.label }}<template v-if="quote.billing.units > 1"> × {{ quote.billing.units }}</template></span>
            <strong class="whitespace-nowrap tabular-nums">{{ quote.billing.basis === 'forfait' && !quote.billing.amount ? 'forfait' : money(quote.billing.amount) }}</strong>
          </div>
          <p class="text-texte-secondaire">Rien à encaisser · facture du mois</p>
        </template>
        <template v-else-if="quote">
          <div class="flex justify-between gap-3">
            <span class="text-texte-secondaire">Livraison ({{ form.fee_payer === 'merchant' ? 'payée par le client' : form.fee_payer === 'recipient' ? 'payée par le destinataire' : 'qui paie ?' }})</span>
            <strong class="tabular-nums">{{ money(quote.total) }}</strong>
          </div>
          <div class="flex justify-between gap-3"><span class="text-texte-secondaire">Le livreur encaisse</span><strong class="tabular-nums">{{ money(codAmount) }}</strong></div>
        </template>
        <p v-else class="text-texte-secondaire">{{ form.delivery_zone_id ? 'Calcul du prix…' : 'Choisissez la commune pour voir le prix.' }}</p>
      </div>
      <div class="flex gap-2 lg:flex-col">
        <button type="submit" class="btn-primary min-h-12 flex-1 text-base" :disabled="saving" title="Ctrl + Entrée">{{ saving ? 'Enregistrement…' : saveLabel }}</button>
        <button type="button" class="btn-secondary min-h-12 lg:min-h-10" :disabled="saving" title="Garde le client pour enchaîner les saisies" aria-label="Enregistrer et nouvelle" @click="submit(true)"><span class="lg:hidden">Et nouvelle</span><span class="hidden lg:inline">Enregistrer et nouvelle</span></button>
      </div>
      <p class="hidden text-center text-sm text-texte-secondaire lg:block">Ctrl + Entrée pour enregistrer</p>
    </aside>
  </form>
</template>

<script setup>
import Icone from './ui/Icone.vue'
import SearchSelect from './SearchSelect.vue'
import ChoiceCards from './ChoiceCards.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../bootstrap/axios'
import { useAuthStore } from '../stores/auth'
import { money, pickupWord } from '../utils/format'
import { myActivities } from '../utils/activities'
import PasteMessage from './PasteMessage.vue'
import CommuneQuartier from './CommuneQuartier.vue'
import DepartmentFields from './departments/DepartmentFields.vue'
import { useDepartments } from '../composables/useDepartments'
import DestinationSearch from './destinations/DestinationSearch.vue'
import { applyDestination, clearDestination, usesDirectory } from '../utils/destinations'
import { longDay, useDeliveryDate } from '../composables/useDeliveryDate'
import { confirmDialog } from '../composables/useDialog'

const props = defineProps({
  submitLabel: { type: String, default: 'Enregistrer la course' },
})
const emit = defineEmits(['saved', 'saved-again'])

const auth = useAuthStore()
const isMerchant = computed(() => !!auth.user?.merchant_id)

const form = reactive({
  merchant_id: null,
  // E-commerce, distribution ou MAD (parmi celles du client et du périmètre de ce compte)
  activity: null,
  // Lot ponctuel de distribution (vide : contrat du mois)
  billing_plan_id: null,
  recipient_name: '',
  recipient_phone: '',
  recipient_phone2: '',
  delivery_zone_id: null,
  delivery_address: '',
  delivery_landmark: '',
  delivery_scheduled_date: null,
  // Administrateur et dispatch : livrer aujourd'hui malgré l'heure limite ou la journée fermée (confirmé)
  deliver_today_anyway: false,
  delivery_time_slot: null,
  description: '',
  items_amount: 0,
  // Aucun choix par défaut : qui paie la livraison doit être indiqué
  fee_payer: null,
  merchant_reference: '',
  is_express: false,
  is_fragile: false,
  // Distribution, MAD : décharge à faire signer et à rendre au client
  requires_discharge: false,
  discharge_note: '',
  merchant_note: '',
  pickup_zone_id: null,
  pickup_address: '',
  pickup_hub_id: null,
  // Clients sous formule : pli, colis ou chèque, poids, délai (distribution à l'unité)
  shipment_type: null,
  // Plis ou chèques remis ensemble
  shipment_quantity: 1,
  pli_kind: '',
  // Colis : valeur déclarée (F CFA)
  declared_value: null,
  // Départements du client : qui envoie, vers lequel (courrier interne), qui a demandé
  department_id: null,
  from_headquarters: null,
  to_department_id: null,
  to_headquarters: null,
  requested_by: '',
  // Destination de l'annuaire
  destination_id: null,
  weight_kg: null,
  delivery_delay: null,
})
// Dans l'ordre des courses créées (chèque, pli, colis)
const SHIPMENT_TYPES = [
  { value: 'cheque', label: 'Chèque', hint: 'à l\'unité' },
  { value: 'pli', label: 'Pli', hint: '0-500 g' },
  { value: 'colis', label: 'Colis', hint: '0-5 kg' },
]
const items = ref([])
const hubs = ref([])
const products = ref([])

const zones = ref([])
const merchants = ref([])
const suggestions = ref([])
const quote = ref(null)
const quoteError = ref('')
const error = ref('')
const errors = ref({})
const saving = ref(false)

// Champs remplis par l'analyse d'un message : marqués « à vérifier » jusqu'à leur modification
const formEl = ref(null)
const parsed = reactive({})
const zoneChoices = ref([])
const duplicates = ref([])
const moreOpen = ref(false)
const mark = (key) => (parsed[key] ? 'ring-1 ring-amber-400 bg-amber-50' : '')
const touched = (key) => { delete parsed[key] }

// Jour de livraison : choix obligatoire, « Aujourd'hui » impossible quand la journée est fermée
const { today: deliveryToday, when, options: deliveryOptions, closed, forcible, closedReason, minDate, summary: dateSummary, isChosen: dateChosen, load: loadDeliveryDay, reset: resetDate } = useDeliveryDate(form)

// Aujourd'hui alors que la journée est fermée (administrateur, dispatch) : confirmation, sinon demain
watch(() => form.delivery_scheduled_date, async (date) => {
  if (date !== deliveryToday.value || !forcible.value) {
    form.deliver_today_anyway = false
    return
  }
  if (form.deliver_today_anyway) return
  const yes = await confirmDialog(
    `${closedReason.value} : vous avez pourtant choisi aujourd'hui. Si vous confirmez, la course reste prévue aujourd'hui (elle n'est pas reportée à demain) et le dispatch la voit marquée « Après l'heure limite ».`,
    { title: 'Livrer aujourd\'hui malgré l\'heure limite ?', okLabel: 'Oui, livrer aujourd\'hui', cancelLabel: 'Non, livrer demain', danger: false },
  )
  if (form.delivery_scheduled_date !== date) return
  if (yes) form.deliver_today_anyway = true
  else when.value = 'tomorrow'
})
// « Aujourd'hui » confirmé après la fermeture
const dayCards = computed(() => deliveryOptions.value.map((o) => (o.value === 'today' && form.deliver_today_anyway ? { ...o, description: 'hors délai · confirmé' } : o)))

// Jour choisi : l'erreur disparaît
watch(dateChosen, (chosen) => { if (chosen && errors.value.when) errors.value = {} })

// Numéro ivoirien affiché comme on le tape (07 07 12 34 56)
const localPhone = (phone) => (phone || '').replace(/^\+225/, '')
const joinAddress = (...parts) => parts.map((p) => (p || '').trim()).filter(Boolean).join(', ')

function applyParsed(data) {
  Object.keys(parsed).forEach((k) => delete parsed[k])
  const set = (key, value) => {
    if (value === undefined || value === null || value === '') return
    form[key] = value
    parsed[key] = true
  }
  set('recipient_name', data.recipient_name)
  set('recipient_phone', localPhone(data.recipient_phone))
  set('recipient_phone2', localPhone(data.recipient_phone2))
  set('delivery_address', joinAddress(data.delivery_address, data.delivery_landmark))
  set('items_amount', data.items_amount)
  set('fee_payer', data.fee_payer)
  set('description', data.description)
  set('merchant_note', data.merchant_note)
  zoneChoices.value = data.zones || []
  if (zoneChoices.value.length) set('delivery_zone_id', zoneChoices.value[0].id)
  if (data.recipient_phone2 || data.description || data.merchant_note) moreOpen.value = true
  checkDuplicates()
}

// Même destinataire chez le même client ces dernières 24 h : risque de doublon
async function checkDuplicates() {
  duplicates.value = []
  if (form.recipient_phone.replace(/\D/g, '').length < 8 || !merchantId.value) return
  try {
    const { data } = await http.get('/orders/duplicates', { params: { recipient_phone: form.recipient_phone, merchant_id: isMerchant.value ? undefined : merchantId.value } })
    duplicates.value = data.data
  } catch {
    // Simple alerte : sans réponse, on n'affiche rien
  }
}

const itemsTotal = computed(() => items.value.reduce((sum, i) => sum + (i.quantity || 0) * (i.unit_price || 0), 0))
const merchantId = computed(() => (isMerchant.value ? auth.user.merchant_id : form.merchant_id))
// Annuaire des destinations : proposé pour les activités choisies par l'administrateur
const directory = computed(() => usesDirectory(auth.user?.company, form.activity, isMerchant.value))
const destination = ref(null)
function pickDestination(d) {
  destination.value = d
  applyDestination(form, d)
}
watch(directory, (v) => { if (!v && destination.value) { destination.value = null; form.destination_id = null } })
// Courrier interne : vers un autre département ou vers le siège
const recipientKind = ref('person')
const internalMail = computed(() => recipientKind.value !== 'person')
const departments = useDepartments(computed(() => (isMerchant.value ? auth.user.merchant_id : form.merchant_id)), { mine: isMerchant.value })
const client = computed(() => (isMerchant.value ? auth.user?.merchant : merchants.value.find((m) => m.id === form.merchant_id)) || null)
const activityChoices = computed(() => {
  const own = client.value?.activities || []
  return myActivities(auth.user).filter((a) => own.includes(a.value))
})
// Activités en grandes cartes, comme dans l'application client
const activityCards = computed(() => activityChoices.value.map((a) => ({
  ...a,
  icon: { ecommerce: 'marchand', distribution: 'mail', mad: 'livreur' }[a.value],
  description: { ecommerce: 'montant encaissé', distribution: 'plis, colis, chèques', mad: 'livreurs attitrés' }[a.value],
})))
const activityLabel = computed(() => activityChoices.value.find((a) => a.value === form.activity)?.label || '')
// Qui paie la livraison : deux cartes
const payerCards = computed(() => [
  { value: 'recipient', label: 'Le destinataire', icon: 'client', description: 'ajoutée à l\'encaissement' },
  { value: 'merchant', label: isMerchant.value ? 'Moi' : 'Le client', icon: 'marchand', description: 'déduite du reversement' },
])
// Récapitulatif : commune ou quartier, destinataire, options remplies
const zoneLabel = (id) => {
  const zone = zones.value.find((z) => z.id === id)
  return zone ? zone.full_name || zone.name : ''
}
const recipientSummary = computed(() => [form.recipient_name, form.recipient_phone].filter(Boolean).join(' · '))
const extrasSummary = computed(() => [
  form.merchant_note && 'message au livreur',
  form.recipient_phone2 && 'autre numéro',
  form.merchant_reference && `réf. ${form.merchant_reference}`,
  !billingPlan.value && form.description && form.description,
].filter(Boolean).join(' · '))
watch(activityChoices, (choices) => {
  if (!choices.some((a) => a.value === form.activity)) {
    form.activity = (choices.find((a) => a.value === 'ecommerce') || choices[0])?.value ?? null
  }
}, { immediate: true })
// Formule de facturation de l'activité choisie (distribution, MAD) : null pour l'e-commerce
const contractPlan = computed(() => (form.activity && form.activity !== 'ecommerce'
  ? client.value?.billing_plans?.find((p) => p.activity === form.activity)
  : null) || null)
// Lots ponctuels ouverts (distribution) ; sans contrat, la course va forcément dans un lot
const lots = computed(() => (form.activity === 'distribution' ? client.value?.lots || [] : []))
watch([lots, contractPlan], () => {
  if (!lots.value.some((l) => l.id === form.billing_plan_id)) {
    form.billing_plan_id = contractPlan.value || !lots.value.length ? null : lots.value[0].id
  }
}, { immediate: true })
const billingPlan = computed(() => lots.value.find((l) => l.id === form.billing_plan_id) || contractPlan.value)
// Distribution, MAD : rien à encaisser (pas de montant, frais sur la facture du mois)
const billed = computed(() => !!form.activity && form.activity !== 'ecommerce')
// Autre client, autre activité ou client sans départements : retour à « Une autre personne »
watch(() => [form.merchant_id, form.activity, departments.all.value.length], () => {
  if (!billed.value || !departments.all.value.length) recipientKind.value = 'person'
})
// Types d'envoi remis ensemble (chèque, pli, colis) : le premier donne le type de la course
const SHIPMENT_ORDER = ['cheque', 'pli', 'colis']
const shipmentTypes = ref([])
const quantities = reactive({ cheque: 1, pli: 1, colis: 1 })
function toggleType(type) {
  if (!shipmentTypes.value.includes(type)) shipmentTypes.value = SHIPMENT_ORDER.filter((t) => t === type || shipmentTypes.value.includes(t))
  else if (shipmentTypes.value.length > 1) shipmentTypes.value = shipmentTypes.value.filter((t) => t !== type)
}
// Nombre de plis, de chèques ou de colis (plusieurs colis : facturés comme un seul, sur leur poids total)
const quantityTypes = computed(() => (billingPlan.value ? shipmentTypes.value : []))
const shipmentContents = computed(() => shipmentTypes.value.map((type) => ({ type, quantity: Math.max(1, quantities[type] || 1) })))
const severalColis = computed(() => !!billingPlan.value && shipmentTypes.value.includes('colis') && quantities.colis > 1)
const contentLabel = (type, n) => (n > 1 ? `${n} ${{ pli: 'plis', cheque: 'chèques', colis: 'colis' }[type]}` : `1 ${{ pli: 'pli', cheque: 'chèque', colis: 'colis' }[type]}`)
watch(shipmentContents, (lines) => {
  form.shipment_type = lines[0]?.type ?? null
  form.shipment_quantity = lines[0]?.quantity ?? 1
}, { deep: true })
// Valeur déclarée et contenu : seulement avec un colis
watch(shipmentTypes, (types) => { if (!types.includes('colis')) form.declared_value = null })
const pliKinds = computed(() => (auth.user?.company?.shipment_settings?.pli_kinds || []).filter((k) => k.toLowerCase() !== 'autre'))
const proofText = computed(() => {
  const p = billingPlan.value?.proof || {}
  return [p.proof_name && 'le nom de la personne qui reçoit', p.proof_signature && 'sa signature', p.receipt_label ? 'l\'accusé de réception signé et tamponné (photo)' : p.proof_photo && 'une photo de la décharge'].filter(Boolean).join(', ')
})
watch(billingPlan, (plan) => {
  shipmentTypes.value = plan ? (shipmentTypes.value.length ? shipmentTypes.value : ['colis']) : []
  form.delivery_delay = plan && !plan.has_forfait ? (form.delivery_delay || plan.delivery_delay) : null
}, { immediate: true })
watch(billed, (value) => {
  if (!value) return
  form.items_amount = 0
  form.fee_payer = 'merchant'
}, { immediate: true })
const hubZoneId = computed(() => hubs.value.find((h) => h.id === form.pickup_hub_id)?.zone_id)

// Disponible du produit à l'emplacement choisi (chez le client ou à l'entrepôt)
function availableAt(product) {
  return product.levels?.find((l) => (l.hub_id ?? null) === (form.pickup_hub_id ?? null))?.available ?? 0
}

function pickProduct(item) {
  const product = products.value.find((p) => p.id === item.product_id)
  if (product) item.unit_price = product.price
}

async function loadProducts() {
  products.value = []
  // Produits : catalogue ou stock, selon la formule de l'entreprise
  if (!merchantId.value) return
  products.value = (await http.get('/products', { params: { merchant_id: merchantId.value, per_page: 200 } })).data.data
}

watch(itemsTotal, (total) => {
  // Distribution, MAD : les articles sortent du stock, sans montant à encaisser
  if (items.value.length && !billed.value) form.items_amount = total
})
watch(() => form.pickup_hub_id, (hub) => {
  if (hub) items.value = items.value.filter((i) => i.product_id !== undefined)
})

const codAmount = computed(() => (form.items_amount || 0) + (form.fee_payer === 'recipient' && quote.value ? quote.value.total : 0))

onMounted(async () => {
  loadDeliveryDay()
  const requests = [http.get('/zones'), http.get('/hubs').catch(() => ({ data: { data: [] } }))]
  if (!isMerchant.value) requests.push(http.get('/merchants', { params: { per_page: 200, status: 'active' } }))
  const [z, h, m] = await Promise.all(requests)
  zones.value = z.data.data
  hubs.value = h.data.data
  if (m) merchants.value = m.data.data
  loadProducts()
})

watch(() => form.merchant_id, () => {
  items.value = []
  loadProducts()
  checkDuplicates()
})

// Devis en direct
let quoteTimer
watch(
  () => [form.merchant_id, form.activity, form.billing_plan_id, form.delivery_zone_id, form.pickup_zone_id, form.pickup_hub_id, form.is_express, form.is_fragile, form.shipment_type, form.shipment_quantity, form.delivery_delay, form.weight_kg, JSON.stringify(shipmentContents.value)],
  () => {
    clearTimeout(quoteTimer)
    quoteTimer = setTimeout(fetchQuote, 250)
  },
)

const saveLabel = computed(() => props.submitLabel)

async function fetchQuote() {
  quote.value = null
  quoteError.value = ''
  if (!form.delivery_zone_id || (!isMerchant.value && !form.merchant_id)) return
  try {
    const { data } = await http.post('/quotes', {
      merchant_id: isMerchant.value ? undefined : form.merchant_id,
      activity: form.activity || undefined,
      billing_plan_id: form.billing_plan_id || undefined,
      delivery_zone_id: form.delivery_zone_id,
      pickup_zone_id: hubZoneId.value || form.pickup_zone_id || undefined,
      is_express: form.is_express,
      is_fragile: form.is_fragile,
      shipment_type: form.shipment_type || undefined,
      shipment_quantity: form.shipment_quantity > 1 ? form.shipment_quantity : undefined,
      // Plusieurs types d'envoi : une ligne de facturation par type
      shipment_contents: billingPlan.value && shipmentTypes.value.length > 1 ? shipmentContents.value : undefined,
      delivery_delay: form.delivery_delay || undefined,
      weight_kg: form.weight_kg || undefined,
    })
    quote.value = data.data
  } catch (e) {
    quoteError.value = apiErrorMessage(e)
  }
}

let searchTimer
function searchRecipients() {
  clearTimeout(searchTimer)
  const term = form.recipient_phone.replace(/\s/g, '')
  if (term.length < 4 || (!isMerchant.value && !form.merchant_id)) {
    suggestions.value = []
    return
  }
  searchTimer = setTimeout(async () => {
    const { data } = await http.get('/recipients', {
      params: { search: term.slice(-8), merchant_id: isMerchant.value ? undefined : form.merchant_id },
    })
    suggestions.value = data.data
  }, 250)
}

function pickRecipient(r) {
  Object.assign(form, {
    recipient_name: r.name || '',
    recipient_phone: r.phone,
    recipient_phone2: r.phone2 || '',
    delivery_zone_id: r.zone_id,
    delivery_address: joinAddress(r.address, r.landmark),
  })
  suggestions.value = []
  checkDuplicates()
}

// Après « Enregistrer et nouvelle » : formulaire vidé, client gardé
const blank = { ...form }
function reset() {
  Object.assign(form, { ...blank, merchant_id: form.merchant_id, activity: form.activity, billing_plan_id: form.billing_plan_id, shipment_type: form.shipment_type, delivery_delay: form.delivery_delay, department_id: form.department_id, from_headquarters: form.from_headquarters, requested_by: form.requested_by, destination_id: null, fee_payer: billingPlan.value ? 'merchant' : null })
  form.shipment_quantity = shipmentContents.value[0]?.quantity ?? 1
  recipientKind.value = 'person'
  items.value = []
  destination.value = null
  zoneChoices.value = []
  duplicates.value = []
  Object.keys(parsed).forEach((k) => delete parsed[k])
  resetDate()
  moreOpen.value = false
  document.getElementById('phone')?.focus()
}

async function submit(again = false) {
  if (saving.value) return
  if (!formEl.value?.reportValidity()) return
  saving.value = true
  error.value = ''
  errors.value = {}
  if (!dateChosen.value) {
    errors.value = { when: ['Choisissez quand livrer la course.'] }
    error.value = errors.value.when[0]
    saving.value = false
    document.getElementById('when-field')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    return
  }
  if (!form.fee_payer) {
    errors.value = { fee_payer: ['Indiquez qui paie la livraison : le client ou le destinataire.'] }
    error.value = errors.value.fee_payer[0]
    saving.value = false
    document.getElementById('fee-payer')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    return
  }
  try {
    const payload = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== null))
    if (isMerchant.value) delete payload.merchant_id
    // Décharge : distribution et MAD seulement
    if (!billingPlan.value || !form.requires_discharge) {
      delete payload.requires_discharge
      delete payload.discharge_note
    }
    if (!form.deliver_today_anyway) delete payload.deliver_today_anyway
    if (form.pickup_hub_id) {
      delete payload.pickup_zone_id
      delete payload.pickup_address
    }
    const lines = items.value.filter((i) => i.product_id || i.label?.trim())
    if (lines.length) {
      payload.items = lines.map((i) => (i.product_id
        ? { product_id: i.product_id, quantity: i.quantity || 1, unit_price: i.unit_price || 0 }
        : { label: i.label.trim(), quantity: i.quantity || 1, unit_price: i.unit_price || 0 }))
    }
    // Plusieurs types remis ensemble : distribution, une course par type ; MAD, une seule course
    if (billingPlan.value && shipmentTypes.value.length > 1) payload.shipment_contents = shipmentContents.value
    const { data } = await http.post('/orders', payload)
    data.data.group = data.group || []
    if (again) {
      emit('saved-again', data.data)
      reset()
    } else {
      emit('saved', data.data)
    }
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    error.value = apiErrorMessage(e)
  } finally {
    saving.value = false
  }
}
</script>
