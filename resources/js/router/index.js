import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { ACTIVITY_TABS } from '../utils/courierActivity'
import { SPACES } from '../roles'
import { allowedInApp, appLock } from '../native'
import { spaceForPath } from '../bootstrap/session'
import { SETTINGS_PERMISSIONS } from '../utils/permissions'

const shared = {
  dashboard: () => import('../views/shared/Dashboard.vue'),
  orders: () => import('../views/shared/OrderList.vue'),
  orderCreate: () => import('../views/shared/OrderCreate.vue'),
  orderDetail: () => import('../views/shared/OrderDetail.vue'),
  payoutDetail: () => import('../views/shared/PayoutDetail.vue'),
  clientInvoice: () => import('../views/shared/ClientInvoiceView.vue'),
}

const mobile = {
  notifications: () => import('../views/mobile/Notifications.vue'),
  profile: () => import('../views/mobile/Profile.vue'),
}

const routes = [
  // Bouton « Connecter WhatsApp » : fenêtre de Meta ouverte depuis l'adresse de l'application (ticket)
  { path: '/invitation/:token', name: 'invitation', component: () => import('../views/auth/Invitation.vue'), meta: { public: true } },
  { path: '/connecter-whatsapp', name: 'whatsapp-connect', component: () => import('../views/auth/WhatsAppConnect.vue'), meta: { public: true } },
  // Connexion en un clic d'une application (Jibiat Marchand) au compte du client : la page gère
  // elle-même la session de l'espace client (connexion, ouverture de compte ou demande, autorisation)
  { path: '/marchand/connecter', name: 'app-connect', component: () => import('../views/auth/AppConnect.vue'), meta: { public: true } },
  // Pages de connexion : clients à la racine (page d'accueil du site), équipe et livreurs dans leur espace.
  // Une fois connecté, chacun est renvoyé vers son espace, quelle que soit la page utilisée.
  { path: '/', name: 'home', component: () => import('../views/auth/MerchantHome.vue'), meta: { guest: true } },
  { path: '/admin/connexion', name: 'login-staff', component: () => import('../views/auth/StaffLogin.vue'), meta: { guest: true } },
  // Double authentification obligatoire pas encore activée : seule page ouverte (hors du menu de l'équipe)
  { path: '/admin/double-authentification', name: 'two-factor-required', component: () => import('../views/auth/TwoFactorRequired.vue') },
  // Application client installée : sa connexion reste dans son espace (/marchand), sinon
  // Chrome la confond avec l'application livreur (une application couvrant « / » couvre aussi /livreur)
  { path: '/marchand/connexion', name: 'login-merchant-app', component: () => import('../views/auth/MerchantHome.vue'), meta: { guest: true } },
  { path: '/livreur/connexion', name: 'login-courier', component: () => import('../views/auth/CourierLogin.vue'), meta: { guest: true } },
  { path: '/mecanicien/connexion', name: 'login-mechanic', component: () => import('../views/auth/MechanicLogin.vue'), meta: { guest: true } },
  // Inscription des clients et mot de passe oublié (numéro vérifié par WhatsApp ou SMS)
  { path: '/inscription', name: 'signup', component: () => import('../views/auth/Signup.vue'), meta: { guest: true } },
  { path: '/mot-de-passe-oublie', name: 'forgot-password', component: () => import('../views/auth/ForgotPassword.vue'), meta: { guest: true } },
  // Ancienne adresse de connexion
  { path: '/login', redirect: (to) => ({ path: '/', query: to.query }) },
  // Pages publiques (destinataire)
  { path: '/b/:slug', name: 'shop', component: () => import('../views/shop/ShopPage.vue'), meta: { public: true } },
  { path: '/suivi/:code?', name: 'tracking', component: () => import('../views/Tracking.vue'), meta: { public: true } },
  { path: '/reporter/:token', name: 'reschedule', component: () => import('../views/Reschedule.vue'), meta: { public: true } },
  {
    path: '/etiquette/:id',
    name: 'label',
    component: () => import('../views/Label.vue'),
    meta: { roles: [...SPACES.admin, ...SPACES.marchand] },
  },
  // Étiquette partagée par l'API publique (Jibiat Marchand) : lien signé, sans connexion
  { path: '/etiquette-partagee/:id(\\d+)/:expires(\\d+)/:token', name: 'shared-label', component: () => import('../views/Label.vue'), meta: { public: true } },
  {
    path: '/etiquettes',
    name: 'labels',
    component: () => import('../views/Label.vue'),
    meta: { roles: [...SPACES.admin, ...SPACES.marchand] },
  },
  {
    // Rapport mensuel imprimable de l'entreprise (PDF par l'impression)
    path: '/admin/rapport-mensuel',
    name: 'monthly-report',
    component: () => import('../views/MonthlyReport.vue'),
    meta: { roles: SPACES.admin },
  },
  {
    path: '/feuille-de-route',
    name: 'route-sheet',
    component: () => import('../views/RouteSheet.vue'),
    meta: { roles: SPACES.admin },
  },
  {
    path: '/bordereau/:id(\\d+)',
    name: 'department-slip',
    component: () => import('../views/DepartmentSlipPrint.vue'),
    meta: { roles: [...SPACES.admin, ...SPACES.marchand] },
  },
  {
    path: '/bon-de-decharges/:id(\\d+)',
    name: 'discharge-slip',
    component: () => import('../views/DischargeSlipPrint.vue'),
    meta: { roles: [...SPACES.admin, ...SPACES.marchand, ...SPACES.livreur] },
  },
  {
    path: '/bon-de-retour/:id',
    name: 'return-slip',
    component: () => import('../views/ReturnSlipPrint.vue'),
    meta: { roles: [...SPACES.admin, ...SPACES.marchand, ...SPACES.livreur] },
  },
  {
    path: '/admin',
    component: () => import('../layouts/AdminLayout.vue'),
    meta: { roles: SPACES.admin },
    children: [
      { path: '', name: 'admin', component: shared.dashboard },
      { path: 'statistiques', component: () => import('../views/admin/StatisticsHome.vue'), meta: { permission: 'orders.view' } },
      // Ancienne adresse des vues de direction : elles ouvrent la page Statistiques
      { path: 'direction', redirect: '/admin/statistiques' },
      // Mon compte : mot de passe de la personne connectée (bouton profil de l'en-tête)
      { path: 'mon-compte', component: () => import('../views/admin/Account.vue') },
      { path: 'courses', component: shared.orders, meta: { permission: 'orders.view' } },
      { path: 'courses/nouvelle', component: shared.orderCreate, meta: { permission: 'orders.create' } },
      { path: 'courses/import', component: () => import('../views/admin/OrderImport.vue'), meta: { permission: 'orders.create' } },
      // Courses non traitées : jour de livraison dépassé, plus dans la règle de l'activité
      // Courses en retard : pas ramassées (à reporter), ramassées pas livrées, toutes (anciennes pages, en onglets)
      { path: 'courses/en-retard', component: () => import('../views/admin/LateOrders.vue'), meta: { permission: 'orders.dispatch' } },
      { path: 'courses/non-traitees', redirect: (to) => ({ path: '/admin/courses/en-retard', query: { ...to.query, onglet: 'toutes' } }) },
      { path: 'courses/a-reporter', redirect: '/admin/courses/en-retard?onglet=pas-ramassees' },
      { path: 'courses/:id(\\d+)', component: shared.orderDetail, meta: { permission: 'orders.view' } },
      { path: 'marchands', component: () => import('../views/admin/Merchants.vue'), meta: { permission: 'merchants.view' } },
      // Anciennes pages Départements et Comptes : onglets de la fiche du client
      { path: 'marchands/:id(\\d+)/departements', redirect: (to) => ({ path: '/admin/marchands', query: { id: to.params.id, onglet: 'departements' } }) },
      { path: 'marchands/:id(\\d+)/comptes', redirect: (to) => ({ path: '/admin/marchands', query: { id: to.params.id, onglet: 'comptes' } }) },
      // Activité des livreurs : écran d'ensemble (liste ou carte, à surveiller) et écrans détaillés : disponibles, pointages, colis en main, remontées terrain
      {
        path: 'activite',
        component: () => import('../views/admin/activity/CourierActivity.vue'),
        meta: { permission: ACTIVITY_TABS.map((t) => t.permission) },
        children: [
          // Écran d'ensemble : livreurs en liste ou sur la carte, remontées terrain et colis gardés à côté
          {
            path: '',
            component: () => import('../views/admin/activity/ActivityBoard.vue'),
            props: { view: 'liste' },
            meta: { permission: 'orders.dispatch' },
            // Sans le suivi du jour (remontées seulement) : le premier écran permis
            beforeEnter: () => {
              const auth = useAuthStore()
              return auth.can('orders.dispatch') ? true : (ACTIVITY_TABS.find((t) => auth.can(t.permission))?.to ?? '/admin')
            },
          },
          { path: 'carte', component: () => import('../views/admin/activity/ActivityBoard.vue'), props: { view: 'carte' }, meta: { permission: 'orders.dispatch' } },
          { path: 'disponibles', component: () => import('../views/admin/CourierAvailability.vue'), meta: { permission: 'orders.dispatch' } },
          { path: 'pointages', component: () => import('../views/admin/Shifts.vue'), meta: { permission: 'orders.dispatch' } },
          { path: 'colis', component: () => import('../views/admin/HeldParcels.vue'), meta: { permission: 'orders.dispatch' } },
          { path: 'remontees', component: () => import('../views/admin/FieldReports.vue'), meta: { permission: 'field_events.manage' } },
          // Le planning a sa page à lui (menu Livraison › Planning des livreurs) : ancienne adresse d'onglet
          { path: 'planning', redirect: (to) => ({ path: '/admin/planning', query: to.query }) },
        ],
      },
      { path: 'activite/mural', component: () => import('../views/admin/activity/WallScreen.vue'), meta: { permission: 'orders.dispatch' } },
      // Anciennes adresses (liens des notifications, favoris) : vers l'onglet, en gardant les paramètres
      { path: 'carte', redirect: (to) => ({ path: '/admin/activite/carte', query: to.query }) },
      { path: 'pointages', redirect: (to) => ({ path: '/admin/activite/pointages', query: to.query }) },
      { path: 'disponibilites', redirect: (to) => ({ path: '/admin/activite/disponibles', query: to.query }) },
      { path: 'colis-livreurs', redirect: (to) => ({ path: '/admin/activite/colis', query: to.query }) },
      { path: 'terrain', redirect: (to) => ({ path: '/admin/activite/remontees', query: to.query }) },
      // Livraison › Planning des livreurs : une page à part, hors de l'activité des livreurs
      { path: 'planning', component: () => import('../views/admin/Planning.vue'), meta: { permission: 'planning.manage' } },
      { path: 'retours', component: () => import('../views/admin/MerchantReturns.vue'), meta: { permission: 'orders.dispatch' } },
      { path: 'livreurs', component: () => import('../views/admin/Couriers.vue'), meta: { permission: ['orders.dispatch', 'couriers.manage', 'ratings.manage'] } },
      { path: 'livreurs/:id(\\d+)', component: () => import('../views/admin/CourierProfile.vue'), meta: { permission: ['orders.dispatch', 'couriers.manage', 'ratings.manage'] } },
      { path: 'utilisateurs', component: () => import('../views/admin/Users.vue'), meta: { permission: 'users.view' } },
      { path: 'roles', component: () => import('../views/admin/Roles.vue'), meta: { permission: 'users.view' } },
      // Zones et tarifs : une seule page (anciennes pages Zones, Tarifs de livraison et Tarifs distribution)
      { path: 'zones', component: () => import('../views/admin/Delivery.vue'), meta: { permission: ['zones.manage', 'pricing.manage', 'rates.manage'] } },
      { path: 'tarifs', redirect: '/admin/zones' },
      { path: 'paie-livreurs', component: () => import('../views/admin/PayPlans.vue'), meta: { permission: 'pay.manage' } },
      { path: 'stock', component: () => import('../views/admin/Stock.vue'), meta: { permission: 'stock.manage' } },
      { path: 'caisse', component: () => import('../views/admin/Finance.vue'), meta: { permission: 'finance.view' } },
      { path: 'caisse/reversements/:id(\\d+)', component: shared.payoutDetail, meta: { permission: 'finance.view' } },
      // Factures du mois des clients sous formule (distribution, MAD)
      { path: 'factures', component: () => import('../views/admin/ClientInvoices.vue'), meta: { permission: 'invoices.view' } },
      { path: 'factures/:id(\\d+)', component: shared.clientInvoice, meta: { permission: 'invoices.view' } },
      // Chiffre d'affaires par activité (e-commerce, distribution, MAD)
      { path: 'chiffre-affaires', component: () => import('../views/admin/Revenue.vue'), meta: { permission: 'revenue.view' } },
      // Frais fixes de l'entreprise, comptés dans la marge nette des statistiques
      { path: 'frais-fixes', component: () => import('../views/admin/FixedCosts.vue'), meta: { permission: 'fixed_costs.manage' } },
      { path: 'annuaire', component: () => import('../views/admin/Destinations.vue'), meta: { permission: 'destinations.manage' } },
      { path: 'contrats', component: () => import('../views/admin/Contracts.vue'), meta: { permission: 'merchants.view' } },
      // Livraison › Parcours : routine du matin des livreurs en mise à disposition, client par client
      { path: 'parcours', component: () => import('../views/admin/MadRoutines.vue'), meta: { permission: ['rates.manage', 'orders.dispatch', 'merchants.view'] } },
      { path: 'formules', redirect: (to) => ({ path: '/admin/zones', query: { ...to.query, onglet: 'distribution' } }) },
      { path: 'caisse/versements/:id(\\d+)', component: () => import('../views/admin/RemittanceReceipt.vue'), meta: { permission: 'finance.view' } },
      { path: 'caisse/journal', component: () => import('../views/admin/CashJournal.vue'), meta: { permission: 'finance.view' } },
      { path: 'caisse/cloture', component: () => import('../views/admin/CashClosing.vue'), meta: { permission: 'finance.view' } },
      // Réglages par thèmes (l'ancienne page « Paramètres » y mène)
      { path: 'mise-en-route', component: () => import('../views/admin/SetupGuide.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages', component: () => import('../views/admin/settings/SettingsHub.vue'), meta: { permission: SETTINGS_PERMISSIONS } },
      { path: 'reglages/entreprise', component: () => import('../views/admin/settings/SettingsCompany.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages/courses', component: () => import('../views/admin/settings/SettingsOrders.vue'), meta: { permission: 'settings.manage' } },
      // Livraison › Automatisation : validation, journée, ramassage et livraison automatiques, acceptation des missions
      { path: 'automatisation', component: () => import('../views/admin/settings/SettingsOrders.vue'), props: { automation: true }, meta: { permission: 'settings.manage' } },
      { path: 'reglages/notation', component: () => import('../views/admin/settings/SettingsRatings.vue'), meta: { permission: 'ratings.manage' } },
      { path: 'reglages/evenements-terrain', component: () => import('../views/admin/settings/SettingsFieldEvents.vue'), meta: { permission: 'field_events.manage' } },
      { path: 'vehicules', component: () => import('../views/admin/Vehicles.vue'), meta: { permission: 'fleet.manage' } },
      { path: 'vehicules/echeances', component: () => import('../views/admin/VehicleDeadlines.vue'), meta: { permission: 'fleet.manage' } },
      { path: 'vehicules/:id(\\d+)', component: () => import('../views/admin/VehicleDetail.vue'), meta: { permission: 'fleet.manage' } },
      { path: 'reglages/annuaire', component: () => import('../views/admin/settings/SettingsDestinations.vue'), meta: { permission: 'destinations.manage' } },
      { path: 'reglages/departements', component: () => import('../views/admin/settings/SettingsDepartments.vue'), meta: { permission: 'departments.manage' } },
      { path: 'reglages/pointage', component: () => import('../views/admin/settings/SettingsShifts.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages/vehicules', component: () => import('../views/admin/settings/SettingsVehicles.vue'), meta: { permission: 'fleet.manage' } },
      // Ancienne page « Qualité des livreurs » : la note est dans la liste et la fiche de chaque livreur
      { path: 'qualite-livreurs', redirect: (to) => (to.query.livreur ? { path: `/admin/livreurs/${to.query.livreur}`, query: { onglet: 'notes' } } : '/admin/livreurs') },
      { path: 'reglages/facturation', component: () => import('../views/admin/settings/SettingsInvoicing.vue'), meta: { permission: ['settings.manage', 'invoices.manage'] } },
      { path: 'reglages/messages-clients', component: () => import('../views/admin/settings/SettingsMerchantMessages.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages/motifs', component: () => import('../views/admin/settings/SettingsReasons.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages/alertes', component: () => import('../views/admin/settings/SettingsAlerts.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages/e-commercants', component: () => import('../views/admin/settings/SettingsMerchants.vue'), meta: { permission: 'settings.manage' } },
      { path: 'reglages/reprise', component: () => import('../views/admin/settings/SettingsLegacy.vue'), meta: { permission: 'settings.manage' } },
      { path: 'parametres', redirect: '/admin/reglages' },
      { path: 'integrations', component: () => import('../views/admin/Integrations.vue'), meta: { permission: 'integrations.manage' } },
      { path: 'whatsapp', component: () => import('../views/admin/WhatsApp.vue'), meta: { permission: 'messaging.manage' } },
      { path: 'whatsapp/messages', component: () => import('../views/admin/AutomaticMessages.vue'), meta: { permission: 'messaging.manage' } },
      { path: 'whatsapp/options', component: () => import('../views/admin/WhatsAppOptions.vue'), meta: { permission: 'messaging.manage' } },
      { path: 'whatsapp/simulateur', component: () => import('../views/admin/WhatsAppSimulator.vue'), meta: { permission: 'messaging.manage' } },
      { path: 'messages', component: () => import('../views/admin/Inbox.vue'), meta: { permission: 'orders.dispatch' } },
      // Atelier : pannes confiées aux mécaniciens, achats sur place à accorder
      { path: 'atelier', component: () => import('../views/admin/Workshop.vue'), meta: { permission: ['repairs.manage', 'repairs.purchases'] } },
      // Magasin : pièces, consommables, équipements (moyens généraux)
      { path: 'magasin', component: () => import('../views/admin/Supplies.vue'), meta: { permission: 'supplies.manage' } },
    ],
  },
  // Application livreur (PWA mobile)
  {
    path: '/livreur',
    component: () => import('../views/courier/CourierApp.vue'),
    meta: { roles: SPACES.livreur },
    children: [
      { path: '', name: 'livreur', component: () => import('../views/courier/Missions.vue'), meta: { title: 'Mes missions' } },
      { path: 'missions/:id(\\d+)', component: () => import('../views/courier/MissionDetail.vue'), meta: { title: 'Mission', back: true } },
      { path: 'itineraire', component: () => import('../views/courier/RoutePlan.vue'), meta: { title: 'Mon itinéraire', back: true } },
      { path: 'tournee', redirect: '/livreur/itineraire' },
      { path: 'ramassage/:key', component: () => import('../views/courier/PickupGroup.vue'), meta: { title: 'Ramassage', back: true } },
      { path: 'stock', component: () => import('../views/admin/Stock.vue'), meta: { permission: 'stock.manage' } },
      { path: 'caisse', component: () => import('../views/courier/Wallet.vue'), meta: { title: 'Ma caisse' } },
      { path: 'gains', component: () => import('../views/courier/Earnings.vue'), meta: { title: 'Mes gains' } },
      { path: 'messages', component: () => import('../views/courier/Messages.vue'), meta: { title: 'Consignes de l\'agence', back: true } },
      { path: 'retour/:merchant(\\d+)', component: () => import('../views/courier/ReturnGroup.vue'), meta: { title: 'Retour au client', back: true } },
      { path: 'remise/:merchant(\\d+)', component: () => import('../views/courier/ReturnConfirm.vue'), meta: { title: 'Remise au client', back: true } },
      { path: 'retours/:id(\\d+)', component: () => import('../views/courier/ReturnHandOver.vue'), meta: { title: 'Remise au client', back: true } },
      { path: 'decharges/:id(\\d+)', component: () => import('../views/courier/DischargeHandOver.vue'), meta: { title: 'Décharges à rendre', back: true } },
      { path: 'evenements/:id(\\d+)', component: () => import('../views/courier/FieldEvent.vue'), meta: { title: 'Mon signalement', back: true } },
      { path: 'vehicule', component: () => import('../views/courier/MyVehicle.vue'), meta: { title: 'Mon véhicule', back: true } },
      { path: 'vehicule/etat-des-lieux', component: () => import('../views/courier/VehicleCheck.vue'), meta: { title: 'État des lieux', back: true } },
      { path: 'notifications', component: mobile.notifications, meta: { title: 'Notifications', back: true } },
      { path: 'profil', component: mobile.profile, meta: { title: 'Mon profil' } },
      // Les notifications pointent vers /livreur/courses/:id : on renvoie vers la liste des missions
      { path: 'courses/:id', redirect: '/livreur' },
    ],
  },
  // Application mécanicien (PWA mobile) : les pannes à traiter
  {
    path: '/mecanicien',
    component: () => import('../views/mechanic/MechanicApp.vue'),
    meta: { roles: SPACES.mecanicien },
    children: [
      { path: '', name: 'mecanicien', component: () => import('../views/mechanic/Repairs.vue'), meta: { title: 'Mes pannes' } },
      { path: 'pannes/:id(\\d+)', component: () => import('../views/mechanic/RepairDetail.vue'), meta: { title: 'Panne', back: true } },
      { path: 'pannes/:id(\\d+)/diagnostic', component: () => import('../views/mechanic/RepairDiagnosis.vue'), meta: { title: 'Diagnostic', back: true } },
      { path: 'pannes/:id(\\d+)/cloture', component: () => import('../views/mechanic/RepairClose.vue'), meta: { title: 'Clôturer', back: true } },
      { path: 'vehicules', component: () => import('../views/mechanic/Vehicles.vue'), meta: { title: 'Véhicules' } },
      { path: 'pieces', component: () => import('../views/mechanic/Supplies.vue'), meta: { title: 'Mes pièces' } },
      { path: 'vehicules/:id(\\d+)', component: () => import('../views/mechanic/VehicleView.vue'), meta: { title: 'Véhicule', back: true } },
      { path: 'notifications', component: mobile.notifications, meta: { title: 'Notifications', back: true } },
      { path: 'profil', component: mobile.profile, meta: { title: 'Mon profil' } },
    ],
  },
  // Application client (PWA mobile)
  {
    path: '/marchand',
    component: () => import('../views/merchant/MerchantApp.vue'),
    meta: { roles: SPACES.marchand },
    children: [
      { path: '', name: 'marchand', component: () => import('../views/merchant/Home.vue') },
      { path: 'courses', component: () => import('../views/merchant/Orders.vue'), meta: { title: 'Mes courses' } },
      { path: 'statistiques', component: () => import('../views/merchant/Stats.vue'), meta: { title: 'Mes statistiques', back: true } },
      { path: 'courses/nouvelle', component: () => import('../views/merchant/NewOrder.vue'), meta: { title: 'Nouvelle course', back: true, permission: 'orders.create', hideTabs: true } },
      { path: 'courses/import', component: () => import('../views/merchant/OrderImport.vue'), meta: { title: 'Importer des courses', back: true, permission: 'orders.create', hideTabs: true } },
      { path: 'boutique', component: () => import('../views/merchant/Shop.vue'), meta: { title: 'Ma boutique en ligne', back: true, permission: 'integrations.manage' } },
      { path: 'integrations', component: () => import('../views/merchant/Integrations.vue'), meta: { title: 'Intégrations', back: true, permission: 'integrations.manage' } },
      { path: 'courses/:id(\\d+)', component: () => import('../views/merchant/OrderView.vue'), meta: { title: 'Course', back: true } },
      { path: 'stock', component: () => import('../views/merchant/Stock.vue'), meta: { title: 'Mon stock' } },
      { path: 'departements', component: () => import('../views/merchant/Departments.vue'), meta: { title: 'Mes départements', back: true } },
      { path: 'equipe', component: () => import('../views/merchant/Team.vue'), meta: { title: 'Mon équipe', back: true, roles: ['merchant_owner', 'merchant_manager'] } },
      { path: 'lieu-de-ramassage', component: () => import('../views/merchant/PickupLocation.vue'), meta: { title: 'Lieu de ramassage', collectTitle: 'Lieu de collecte', back: true } },
      { path: 'paiements', component: () => import('../views/merchant/Payments.vue'), meta: { title: 'Mon argent', permission: 'finance.view' } },
      { path: 'paiements/:id(\\d+)', component: () => import('../views/merchant/PayoutView.vue'), meta: { title: 'Relevé', back: true, permission: 'finance.view' } },
      { path: 'factures', component: () => import('../views/merchant/Invoices.vue'), meta: { title: 'Mes factures', back: true, permission: 'finance.view' } },
      { path: 'factures/:id(\\d+)', component: shared.clientInvoice, meta: { title: 'Facture', back: true, permission: 'finance.view' } },
      // Rapports mensuels envoyés par l'équipe (clients sous contrat)
      { path: 'rapports', component: () => import('../views/merchant/Reports.vue'), meta: { title: 'Mes rapports', back: true, roles: ['merchant_owner', 'merchant_manager'] } },
      { path: 'rapports/:id(\\d+)', component: () => import('../views/merchant/ReportView.vue'), meta: { title: 'Rapport du mois', back: true, roles: ['merchant_owner', 'merchant_manager'] } },
      { path: 'notifications', component: mobile.notifications, meta: { title: 'Notifications', back: true } },
      { path: 'a-noter', component: () => import('../views/merchant/RateCourses.vue'), meta: { title: 'Noter les livreurs', back: true } },
      { path: 'mes-parcours', component: () => import('../views/merchant/MyRoutines.vue'), meta: { title: 'Parcours de mes livreurs', back: true } },
      { path: 'mes-livreurs', component: () => import('../views/merchant/MyCouriers.vue'), meta: { title: 'Mes livreurs', back: true } },
      { path: 'mes-notifications', component: () => import('../views/merchant/NotificationSettings.vue'), meta: { title: 'Mes notifications', back: true } },
      { path: 'moyens-de-paiement', component: () => import('../views/merchant/PaymentMethods.vue'), meta: { title: 'Comment être payé', back: true, permission: 'finance.view' } },
      { path: 'profil', component: mobile.profile, meta: { title: 'Mon profil' } },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

// Page de connexion de l'espace demandé, avec retour à la page voulue après connexion
function loginFor(to) {
  const login = appLock()?.login || (to.path.startsWith('/admin') ? '/admin/connexion' : to.path.startsWith('/livreur') ? '/livreur/connexion' : to.path.startsWith('/mecanicien') ? '/mecanicien/connexion' : '/')
  return { path: login, query: to.path !== login && !['/admin', '/livreur', '/mecanicien', '/marchand'].includes(to.path) ? { redirect: to.fullPath } : {} }
}

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  // Application (Android, ou installée depuis le navigateur) : seulement les pages de son espace
  const lock = appLock()
  if (lock) {
    if (!allowedInApp(to.path)) return auth.isAuthenticated ? lock.home : lock.login
    if (to.path === '/' && lock.login !== '/') return auth.isAuthenticated ? lock.home : lock.login
  }

  // Chaque espace a sa propre session (client, livreur, équipe)
  auth.useSpace(spaceForPath(to.path))

  if (to.meta.public) return true

  if (auth.isAuthenticated && !auth.user) {
    try {
      await auth.fetchUser()
    } catch {
      auth.clear()
    }
  }

  if (!auth.user) {
    return to.meta.guest ? true : loginFor(to)
  }

  // Administrateurs, caisse, factures : la double authentification d'abord
  if (auth.mustEnableTwoFactor) return to.name === 'two-factor-required' ? true : { name: 'two-factor-required' }
  if (to.name === 'two-factor-required') return auth.homeRoute

  // Rôles autorisés : on regarde toute la chaîne de routes (layout + page)
  const roles = to.matched.map((r) => r.meta.roles).filter(Boolean).at(-1)
  const permission = to.meta.permission

  if (to.meta.guest || to.path === '/' || (roles && !roles.includes(auth.role)) || (permission && !auth.can(permission))) {
    return auth.homeRoute === to.path ? true : auth.homeRoute
  }

  return true
})

// Nouvelle version mise en ligne pendant que la page était ouverte : les fichiers des pages pas encore visitées
// ont changé de nom et l'ancien n'existe plus. Sans cela, le clic dans le menu ne fait rien jusqu'au rafraîchissement.
// On recharge donc la page demandée (une seule fois par minute, pour ne jamais tourner en boucle).
const RELOAD_KEY = 'reloaded-for-new-version'
function reloadForNewVersion(path) {
  try {
    const last = Number(sessionStorage.getItem(RELOAD_KEY) || 0)
    if (Date.now() - last < 60000) return false
    sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
  } catch {
    // Stockage indisponible : on recharge quand même
  }
  window.location.assign(path)
  return true
}
const isStaleChunk = (error) => /dynamically imported module|Importing a module script failed|error loading dynamically imported module|Failed to load module script/i.test(error?.message || '')

router.onError((error, to) => {
  if (isStaleChunk(error) && reloadForNewVersion(to?.fullPath || window.location.pathname)) return
  console.error(error)
})
export default router
