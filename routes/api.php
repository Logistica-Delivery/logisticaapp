<?php

use App\Enums\Activity;
use App\Enums\ApiScope;
use App\Http\Controllers\Api\Connect\ConnectController;
use App\Http\Controllers\Api\Connect\PublicConnectController;
use App\Http\Controllers\Api\CourierAppUploadController;
use App\Http\Controllers\Api\CspReportController;
use App\Http\Controllers\Api\DirectionApiController;
use App\Http\Controllers\Api\PublicV1\PublicAccountController;
use App\Http\Controllers\Api\PublicV1\PublicApiController;
use App\Http\Controllers\Api\V1\AlertWhatsAppController;
use App\Http\Controllers\Api\V1\ApiKeyController;
use App\Http\Controllers\Api\V1\AppearanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AutomaticMessageController;
use App\Http\Controllers\Api\V1\BillingPlanController;
use App\Http\Controllers\Api\V1\CashClosingController;
use App\Http\Controllers\Api\V1\ClientInvoiceController;
use App\Http\Controllers\Api\V1\ClientRateController;
use App\Http\Controllers\Api\V1\ClientReportController;
use App\Http\Controllers\Api\V1\ClientSpaceController;
use App\Http\Controllers\Api\V1\ClientSupplementController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\ContractDocumentController;
use App\Http\Controllers\Api\V1\CourierActivityController;
use App\Http\Controllers\Api\V1\CourierAvailabilityController;
use App\Http\Controllers\Api\V1\CourierController;
use App\Http\Controllers\Api\V1\CourierDirectoryController;
use App\Http\Controllers\Api\V1\CourierFieldEventController;
use App\Http\Controllers\Api\V1\CourierFileController;
use App\Http\Controllers\Api\V1\CourierMessageController;
use App\Http\Controllers\Api\V1\CourierRatingController;
use App\Http\Controllers\Api\V1\CourierRouteController;
use App\Http\Controllers\Api\V1\CourierShiftController;
use App\Http\Controllers\Api\V1\CourierSpaceController;
use App\Http\Controllers\Api\V1\CourierVehicleController;
use App\Http\Controllers\Api\V1\DeliveryDayController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\DepartmentSlipController;
use App\Http\Controllers\Api\V1\DestinationController;
use App\Http\Controllers\Api\V1\DestinationSectorController;
use App\Http\Controllers\Api\V1\DischargeSlipController;
use App\Http\Controllers\Api\V1\FieldEventController;
use App\Http\Controllers\Api\V1\FieldReportController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\FixedCostController;
use App\Http\Controllers\Api\V1\HubController;
use App\Http\Controllers\Api\V1\InboxController;
use App\Http\Controllers\Api\V1\IncidentReasonController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\LabelController;
use App\Http\Controllers\Api\V1\LegacyImportController;
use App\Http\Controllers\Api\V1\MechanicController;
use App\Http\Controllers\Api\V1\MechanicRepairController;
use App\Http\Controllers\Api\V1\MerchantAccountController;
use App\Http\Controllers\Api\V1\MerchantController;
use App\Http\Controllers\Api\V1\MerchantLocationController;
use App\Http\Controllers\Api\V1\MerchantMessagesController;
use App\Http\Controllers\Api\V1\MerchantNotificationController;
use App\Http\Controllers\Api\V1\MerchantPaymentMethodController;
use App\Http\Controllers\Api\V1\MerchantShopController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OfflineSyncController;
use App\Http\Controllers\Api\V1\OrderActionController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderDraftController;
use App\Http\Controllers\Api\V1\OrderExpenseController;
use App\Http\Controllers\Api\V1\OrderImportController;
use App\Http\Controllers\Api\V1\OrderProposalController;
use App\Http\Controllers\Api\V1\ParcelController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PayPlanController;
use App\Http\Controllers\Api\V1\PickedLateController;
use App\Http\Controllers\Api\V1\PlanningController;
use App\Http\Controllers\Api\V1\PricingGridController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductPhotoController;
use App\Http\Controllers\Api\V1\PublicRescheduleController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\RepairController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RescheduleController;
use App\Http\Controllers\Api\V1\ReturnHandoverController;
use App\Http\Controllers\Api\V1\ReturnSlipController;
use App\Http\Controllers\Api\V1\RevenueController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\RoutineController;
use App\Http\Controllers\Api\V1\SetupGuideController;
use App\Http\Controllers\Api\V1\ShiftController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\SignupController;
use App\Http\Controllers\Api\V1\StatisticsController;
use App\Http\Controllers\Api\V1\StatsIntegrationController;
use App\Http\Controllers\Api\V1\StockMovementController;
use App\Http\Controllers\Api\V1\StorageContractController;
use App\Http\Controllers\Api\V1\SupplyController;
use App\Http\Controllers\Api\V1\TrackingController;
use App\Http\Controllers\Api\V1\TwoFactorController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\Api\V1\WhatsAppSettingsController;
use App\Http\Controllers\Api\V1\WhatsAppSignupController;
use App\Http\Controllers\Api\V1\ZoneController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Webhooks des fournisseurs (authentifiés par signature)
Route::prefix('webhooks')->name('webhooks.')->group(function () {
    Route::get('whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.verify');
    Route::post('whatsapp', [WhatsAppWebhookController::class, 'handle'])->name('whatsapp.handle');
});

// Reprise depuis l'ancienne application (Laravel 5.8) : paquets envoyés par son bouton, avec la clé de reprise
Route::post('legacy-import', [LegacyImportController::class, 'receive'])->middleware('throttle:120,1')->name('legacy-import.receive');

// Application Android des livreurs : APK envoyé par GitHub après compilation (clé d'envoi)
Route::post('internal/courier-app', [CourierAppUploadController::class, 'store'])->middleware('throttle:10,1')->name('courier-app.upload');

// API de direction, lue par Logistica Direction (clé ld_…) : lecture seule, sauf les objectifs. Voir docs/API-DIRECTION.md
Route::prefix('direction/v1')->name('direction.')->middleware('throttle:direction-api')->controller(DirectionApiController::class)->group(function () {
    Route::middleware('direction.key')->group(function () {
        Route::get('me', 'me')->name('me');
        Route::get('overview', 'overview')->name('overview');
        Route::get('forecast', 'forecast')->name('forecast');
        Route::get('simulator', 'simulator')->name('simulator');
        Route::get('activities/{activity}', 'activity')->whereIn('activity', Activity::values())->name('activity');
        Route::get('teams', 'teams')->name('teams');
        Route::get('objectives', 'objectives')->name('objectives');
        Route::get('alerts', 'alerts')->name('alerts');
        Route::get('security', 'security')->name('security');
        // Argent
        Route::get('finances', 'finances')->name('finances');
        Route::get('profitability', 'profitability')->name('profitability');
        Route::get('performance', 'performance')->name('performance');
        Route::get('fixed-costs', 'fixedCosts')->name('fixed-costs');
        // Gouvernance
        Route::get('governance/overview', 'activityOverview')->name('governance.overview');
        Route::get('governance/deliveries', 'deliveries')->name('governance.deliveries');
        Route::get('governance/quality', 'quality')->name('governance.quality');
        Route::get('governance/zones', 'zones')->name('governance.zones');
        Route::get('governance/merchants', 'merchants')->name('governance.merchants');
        Route::get('governance/clients', 'clients')->name('governance.clients');
        Route::get('governance/vehicles', 'vehicles')->name('governance.vehicles');
        Route::get('governance/field-events', 'fieldEvents')->name('governance.field-events');
    });
    // Seule écriture, pour les clés créées avec ce droit
    Route::put('objectives', 'saveObjectives')->middleware('direction.key:objectives')->name('objectives.update');
});

// API publique des marchands (clé API, quota par clé) : contrat documenté dans public/docs/openapi.yaml
Route::prefix('public/v1')->name('public.')->middleware(['api.key', 'throttle:public-api'])->controller(PublicApiController::class)->group(function () {
    $read = 'api.scope:'.ApiScope::OrdersRead->value;
    $write = 'api.scope:'.ApiScope::OrdersWrite->value;

    Route::get('zones', 'zones')->name('zones');
    Route::get('hubs', 'hubs')->name('hubs');
    Route::get('delivery-day', 'deliveryDay')->name('delivery-day');
    // Entreprises (distribution, mise à disposition) : leurs départements et l'annuaire des destinations
    Route::get('departments', 'departments')->name('departments');
    Route::get('destinations', 'destinations')->middleware('throttle:120,1')->name('destinations');
    Route::post('quotes', 'quote')->name('quotes');
    Route::get('orders', 'orders')->middleware($read)->name('orders.index');
    Route::post('orders', 'store')->middleware([$write, 'idempotent'])->name('orders.store');
    Route::get('orders/{trackingCode}', 'show')->middleware($read)->name('orders.show');
    Route::post('orders/{trackingCode}/cancel', 'cancel')->middleware($write)->name('orders.cancel');
    // Contrat 1.10 : nouvelle date d'un colis pas ramassé à sa date
    // Actions du marchand : modifier, décider après un échec, demander le retour, laisser une note
    Route::patch('orders/{trackingCode}', 'update')->middleware($write)->name('orders.update');
    Route::post('orders/{trackingCode}/decision', 'decision')->middleware($write)->name('orders.decision');
    Route::post('orders/{trackingCode}/return-request', 'returnRequest')->middleware($write)->name('orders.return-request');
    Route::post('orders/{trackingCode}/notes', 'note')->middleware($write)->name('orders.notes');
    Route::get('reports/summary', 'summary')->middleware($read)->name('reports.summary');
    Route::get('products', 'products')->middleware('api.scope:'.ApiScope::StockRead->value)->name('products');

    // Compte du marchand : identité, adresses webhook, reversements
    Route::controller(PublicAccountController::class)->group(function () {
        $webhooks = 'api.scope:'.ApiScope::WebhooksWrite->value;
        $payouts = 'api.scope:'.ApiScope::PayoutsRead->value;
        Route::get('me', 'me')->name('me');
        Route::get('webhooks', 'webhooks')->middleware($webhooks)->name('webhooks.index');
        Route::post('webhooks', 'storeWebhook')->middleware($webhooks)->name('webhooks.store');
        Route::delete('webhooks/{webhook}', 'destroyWebhook')->middleware($webhooks)->whereNumber('webhook')->name('webhooks.destroy');
        Route::get('payouts', 'payouts')->middleware($payouts)->name('payouts.index');
        Route::get('payouts/{reference}', 'payout')->middleware($payouts)->name('payouts.show');
    });
});

// Annuaire des entreprises de livraison (adresse de la plateforme) et connexion en un clic d'une application
// au compte d'un e-commerçant (adresse de l'entreprise) ; contrat : directory et connect-token (packages/socle)
Route::get('public/directory', [PublicConnectController::class, 'directory'])->middleware('throttle:60,1')->name('public.directory');
Route::prefix('public/connect')->name('public.connect.')->controller(PublicConnectController::class)->group(function () {
    Route::get('client', 'client')->middleware('throttle:60,1')->name('client');
    Route::post('requests', 'requestAccount')->middleware('throttle:verification-start')->name('requests');
    Route::post('token', 'token')->middleware('throttle:30,1')->name('token');
});

// Photo de preuve d'une course (lien signé et temporaire renvoyé par l'API publique, sans clé)
Route::get('public/v1/attachments/{attachment}', [PublicApiController::class, 'attachment'])
    ->middleware('signed')->whereNumber('attachment')->name('public.attachments.show');

Route::prefix('v1')->name('v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');
    // Connexion, deuxième étape : code de l'application d'authentification ou code de secours
    Route::post('auth/two-factor/verify', [TwoFactorController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('auth.two-factor.verify');

    // Inscription des e-commerçants et mot de passe oublié : numéro vérifié par WhatsApp ou SMS
    Route::get('signup', [SignupController::class, 'options'])->name('signup.options');
    Route::post('signup', [SignupController::class, 'store'])->middleware('throttle:verification-start')->name('signup.store');
    Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:verification-start')->name('password.forgot');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.reset');
    Route::get('verifications/{token}', [VerificationController::class, 'show'])->middleware('throttle:90,1')->name('verifications.show');
    Route::post('verifications/{token}/sms', [VerificationController::class, 'sms'])->middleware('throttle:verification-sms')->name('verifications.sms');
    Route::post('verifications/{token}/code', [VerificationController::class, 'code'])->middleware('throttle:20,1')->name('verifications.code');

    // Page de commande publique d'un marchand (/b/{lien}) : catalogue, devis, commande
    Route::get('shops/{slug}', [ShopController::class, 'show'])->middleware('throttle:60,1')->name('shops.show');
    Route::post('shops/{slug}/quote', [ShopController::class, 'quote'])->middleware('throttle:60,1')->name('shops.quote');
    Route::post('shops/{slug}/orders', [ShopController::class, 'order'])->middleware('throttle:shop-order')->name('shops.order');

    // Bouton « Connecter WhatsApp » : page de jibiat.com ouverte avec un ticket de l'espace de l'entreprise
    Route::post('whatsapp-signup/session', [WhatsAppSignupController::class, 'session'])->middleware('throttle:30,1')->name('whatsapp-signup.session');
    Route::post('whatsapp-signup/complete', [WhatsAppSignupController::class, 'complete'])->middleware('throttle:10,1')->name('whatsapp-signup.complete');

    // Nom, logo et accroche de l'entreprise de livraison (pages de connexion)
    Route::get('branding', [BrandingController::class, 'show'])->name('branding.show');

    // Suivi public d'un colis (destinataire)
    Route::get('tracking/{code}', TrackingController::class)
        ->middleware('throttle:30,1')
        ->name('tracking.show');
    // Le destinataire envoie sa position GPS depuis le lien de suivi
    Route::post('tracking/{code}/location', [TrackingController::class, 'location'])
        ->middleware('throttle:10,1')
        ->name('tracking.location');
    // Étiquette partagée par un lien signé (API publique : Jibiat Marchand)
    // Lien de connexion (équipe, livreurs) : lecture puis ouverture de la session
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:30,1')->name('invitations.show');
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitations.accept');
    // Statistiques pour Google Sheets (=IMPORTDATA) : CSV protégé par la clé secrète du lien
    Route::get('stats-feed/{token}/{dataset}', [StatsIntegrationController::class, 'feed'])->where('dataset', '[a-z]+(\.csv)?')->middleware('throttle:60,1')->name('stats-feed.show');
    Route::get('shared-labels/{order}/{expires}/{token}', [LabelController::class, 'shared'])->whereNumber(['order', 'expires'])->middleware('throttle:60,1')->name('shared-labels.show');
    Route::post('shared-labels/{order}/{expires}/{token}/printed', [LabelController::class, 'sharedPrinted'])->whereNumber(['order', 'expires'])->middleware('throttle:30,1')->name('shared-labels.printed');
    // Note du destinataire sur la livraison (si l'entreprise le propose), avec le code de livraison
    Route::post('tracking/{code}/rating', [CourierRatingController::class, 'rateByRecipient'])
        ->middleware('throttle:10,1')
        ->name('tracking.rating');
    // Nouvelle date des colis pas ramassés (lien du message WhatsApp envoyé à l'e-commerçant)
    Route::get('reschedule/{token}', [PublicRescheduleController::class, 'show'])->middleware('throttle:30,1')->name('reschedule.show');
    Route::post('reschedule/{token}', [PublicRescheduleController::class, 'store'])->middleware('throttle:10,1')->name('reschedule.store');

    Route::middleware(['auth:sanctum', 'active', 'two-factor', 'throttle:tenant'])->group(function () {
        // Étiquettes imprimées (date, nombre d'impressions)
        Route::post('orders/labels/printed', [LabelController::class, 'printed'])->middleware('throttle:60,1')->name('orders.labels.printed');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('auth.password');
        // Double authentification de la personne connectée (Mon compte › Sécurité)
        Route::prefix('auth/two-factor')->name('auth.two-factor.')->controller(TwoFactorController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('setup', 'setup')->middleware('throttle:10,1')->name('setup');
            Route::post('confirm', 'confirm')->middleware('throttle:10,1')->name('confirm');
            Route::post('recovery-codes', 'recoveryCodes')->middleware('throttle:10,1')->name('recovery-codes');
            Route::delete('/', 'destroy')->middleware('throttle:10,1')->name('destroy');
        });
        Route::post('company/logo', [BrandingController::class, 'upload'])->name('company.logo.store');
        Route::delete('company/logo', [BrandingController::class, 'destroy'])->name('company.logo.destroy');
        // Apparence des espaces : couleurs, noms et icônes des applications
        Route::get('company/appearance', [AppearanceController::class, 'show'])->name('company.appearance.show');
        Route::put('company/appearance', [AppearanceController::class, 'update'])->name('company.appearance.update');
        Route::post('company/appearance/icons/{space}', [AppearanceController::class, 'uploadIcon'])->name('company.appearance.icon.store');
        Route::delete('company/appearance/icons/{space}', [AppearanceController::class, 'destroyIcon'])->name('company.appearance.icon.destroy');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        // Notifications push de l'appareil (Web Push)
        Route::get('push', [PushSubscriptionController::class, 'show'])->name('push.show');
        Route::post('push/subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.subscribe');
        Route::delete('push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
        Route::post('push/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:5,1')->name('push.test');

        // Reprise de l'ancienne application : clé à coller dans son bouton, module à y copier
        Route::prefix('company/legacy-import')->name('company.legacy-import.')->middleware('can:settings.manage')->controller(LegacyImportController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('key', 'createKey')->middleware('throttle:10,1')->name('key.store');
            Route::delete('key', 'destroyKey')->name('key.destroy');
            Route::get('module', 'module')->name('module');
        });
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('sensitive')->name('roles.store');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('sensitive')->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('sensitive')->name('roles.destroy');
        Route::apiResource('companies', CompanyController::class)->only(['show', 'update']);
        Route::get('users/{user}/access', [UserController::class, 'access'])->name('users.access');
        // Page Utilisateurs : compteurs, déconnexion de tous les appareils, historique, lien de connexion WhatsApp
        Route::get('users/summary', [UserController::class, 'summary'])->name('users.summary');
        Route::post('users/{user}/logout', [UserController::class, 'logout'])->name('users.logout');
        Route::post('users/{user}/two-factor/reset', [TwoFactorController::class, 'reset'])->name('users.two-factor.reset');
        Route::get('users/{user}/history', [UserController::class, 'history'])->name('users.history');
        // Suppression d'un compte : aperçu (définitive ou archivage, ce qui l'empêche) avant DELETE users/{user}
        Route::get('users/{user}/removal', [UserController::class, 'removal'])->name('users.removal');
        Route::post('users/{user}/invitation', [InvitationController::class, 'store'])->middleware('throttle:20,1')->name('users.invitation');
        Route::apiResource('users', UserController::class);

        // Référentiels
        Route::get('zones', [ZoneController::class, 'index'])->name('zones.index');
        Route::get('zones/cities', [ZoneController::class, 'cities'])->name('zones.cities');
        Route::get('incident-reasons', [ReferenceController::class, 'incidentReasons'])->name('incident-reasons.index');
        Route::get('cancel-reasons', [ReferenceController::class, 'cancelReasons'])->name('cancel-reasons.index');
        Route::get('recipients', [ReferenceController::class, 'recipients'])->name('recipients.index');
        Route::post('quotes', QuoteController::class)->name('quotes.store');
        Route::get('hubs', [HubController::class, 'index'])->name('hubs.index');

        // Réglages › Motifs : non-livraison, ramassage, notes de suivi de l'équipe
        Route::middleware('can:settings.manage')->apiResource('incident-reason-settings', IncidentReasonController::class)
            ->except('show')->parameters(['incident-reason-settings' => 'incidentReason']);

        Route::middleware('can:settings.manage')->group(function () {
            // Parcours de mise en route de l'administrateur
            Route::get('setup', [SetupGuideController::class, 'show'])->name('setup.show');
            Route::post('setup/skip', [SetupGuideController::class, 'skip'])->name('setup.skip');
            Route::post('setup/seen', [SetupGuideController::class, 'seen'])->name('setup.seen');
            Route::post('setup/videos', [SetupGuideController::class, 'videosUpdate'])->name('setup.videos');
            Route::post('setup/test-order', [SetupGuideController::class, 'startTest'])->name('setup.test-order.start');
            Route::delete('setup/test-order', [SetupGuideController::class, 'cleanTest'])->name('setup.test-order.clean');
        });

        // Zones et dépôts
        Route::middleware('can:zones.manage')->group(function () {
            Route::post('zones', [ZoneController::class, 'store'])->name('zones.store');
            Route::post('zones/standard', [ZoneController::class, 'sync'])->name('zones.sync');
            Route::patch('zones/{zone}', [ZoneController::class, 'update'])->name('zones.update');
            Route::delete('zones/{zone}', [ZoneController::class, 'destroy'])->name('zones.destroy');
            Route::post('hubs', [HubController::class, 'store'])->name('hubs.store');
            Route::patch('hubs/{hub}', [HubController::class, 'update'])->name('hubs.update');
        });

        // Grilles de tarifs (la liste sert aussi à rattacher un client à sa grille)
        Route::get('pricing-grids', [PricingGridController::class, 'index'])->name('pricing-grids.index');
        Route::middleware(['can:pricing.manage', 'sensitive'])->group(function () {
            Route::apiResource('pricing-grids', PricingGridController::class)->except('index');
            Route::put('pricing-grids/{pricing_grid}/rules', [PricingGridController::class, 'syncRules'])->name('pricing-grids.rules');
            Route::put('pricing-grids/{pricing_grid}/surcharges', [PricingGridController::class, 'syncSurcharges'])->name('pricing-grids.surcharges');
        });

        // Paie des livreurs : plans de rémunération
        Route::middleware('can:pay.manage')->group(function () {
            Route::post('pay-plans/simulate', [PayPlanController::class, 'simulate'])->middleware('throttle:30,1')->name('pay-plans.simulate');
            Route::apiResource('pay-plans', PayPlanController::class);
        });

        // WhatsApp
        Route::middleware('can:messaging.manage')->group(function () {
            Route::get('whatsapp/settings', [WhatsAppSettingsController::class, 'show'])->name('whatsapp.settings');
            Route::put('whatsapp/settings', [WhatsAppSettingsController::class, 'update'])->name('whatsapp.settings.update');
            // WhatsApp › Messages automatiques : une ligne par message, son interrupteur
            Route::get('whatsapp/messages', [AutomaticMessageController::class, 'index'])->name('whatsapp.messages.index');
            Route::put('whatsapp/messages/{id}', [AutomaticMessageController::class, 'update'])->where('id', '[a-z_]+')->name('whatsapp.messages.update');
            Route::post('whatsapp/test', [WhatsAppSettingsController::class, 'test'])->middleware('throttle:10,1')->name('whatsapp.test');
            Route::post('whatsapp/templates/sync', [WhatsAppSettingsController::class, 'syncTemplates'])->name('whatsapp.templates.sync');
            Route::post('whatsapp/connect', [WhatsAppSettingsController::class, 'connect'])->middleware('throttle:20,1')->name('whatsapp.connect');
            Route::post('whatsapp/signup-ticket', [WhatsAppSignupController::class, 'ticket'])->middleware('throttle:10,1')->name('whatsapp.signup-ticket');
            Route::post('whatsapp/templates/submit', [WhatsAppSettingsController::class, 'submitTemplates'])->middleware('throttle:5,1')->name('whatsapp.templates.submit');
            Route::post('whatsapp/simulate', [WhatsAppSettingsController::class, 'simulate'])->middleware('throttle:60,1')->name('whatsapp.simulate');
            // WhatsApp › Connexion : numéro à part, relié par QR code, pour les alertes des administrateurs
            Route::get('alert-whatsapp', [AlertWhatsAppController::class, 'show'])->middleware('throttle:120,1')->name('alert-whatsapp.show');
            Route::post('alert-whatsapp/connect', [AlertWhatsAppController::class, 'connect'])->middleware('throttle:10,1')->name('alert-whatsapp.connect');
            Route::post('alert-whatsapp/test', [AlertWhatsAppController::class, 'test'])->middleware('throttle:5,1')->name('alert-whatsapp.test');
            Route::delete('alert-whatsapp', [AlertWhatsAppController::class, 'destroy'])->middleware('throttle:10,1')->name('alert-whatsapp.destroy');
            // Messages ordinaires par QR code (connexion officielle pas branchée)
            Route::get('qr-whatsapp', [AlertWhatsAppController::class, 'show'])->defaults('line', 'messages')->middleware('throttle:120,1')->name('qr-whatsapp.show');
            Route::post('qr-whatsapp/connect', [AlertWhatsAppController::class, 'connect'])->defaults('line', 'messages')->middleware('throttle:10,1')->name('qr-whatsapp.connect');
            Route::post('qr-whatsapp/test', [AlertWhatsAppController::class, 'test'])->defaults('line', 'messages')->middleware('throttle:5,1')->name('qr-whatsapp.test');
            Route::delete('qr-whatsapp', [AlertWhatsAppController::class, 'destroy'])->defaults('line', 'messages')->middleware('throttle:10,1')->name('qr-whatsapp.destroy');
        });

        // Remontées terrain des livreurs (notes, problèmes) : consultation et suivi par le dispatch
        Route::middleware('can:field_events.manage')->prefix('field-reports')->name('field-reports.')->group(function () {
            Route::get('/', [FieldReportController::class, 'index'])->name('index');
            Route::get('counts', [FieldReportController::class, 'counts'])->name('counts');
            Route::post('{event}/handle', [FieldReportController::class, 'handle'])->name('handle');
            Route::post('{event}/act', [FieldReportController::class, 'act'])->name('act');
            Route::post('{event}/reopen', [FieldReportController::class, 'reopen'])->name('reopen');
        });

        // Véhicules : parc, papiers, entretien, carnet, location-vente, échéances, statistiques
        Route::middleware('can:fleet.manage')->prefix('vehicles')->name('vehicles.')->controller(VehicleController::class)->group(function () {
            Route::get('catalog', 'catalog')->name('catalog');
            Route::get('counts', 'counts')->name('counts');
            Route::get('deadlines', 'deadlines')->name('deadlines');
            Route::get('stats', 'stats')->name('stats');
            Route::get('courier-documents', 'courierDocuments')->name('courier-documents');
            Route::post('documents', 'storeDocument')->name('documents.store');
            Route::post('documents/{document}', 'updateDocument')->name('documents.update');
            Route::delete('documents/{document}', 'destroyDocument')->name('documents.destroy');
            Route::get('documents/{document}/file', 'showDocumentFile')->name('documents.file');
            Route::delete('logs/{log}', 'destroyLog')->name('logs.destroy');
            Route::get('logs/{log}/photos/{index}', 'logPhoto')->whereNumber('index')->name('logs.photo');
            Route::get('checks/{check}/photos/{index}', 'checkPhoto')->whereNumber('index')->name('checks.photo');
            Route::post('leases/{lease}/payments', 'payLease')->middleware('can:finance.manage')->name('leases.pay');
            Route::post('leases/{lease}/cancel', 'cancelLease')->middleware('can:finance.manage')->name('leases.cancel');
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('{vehicle}', 'show')->whereNumber('vehicle')->name('show');
            Route::patch('{vehicle}', 'update')->name('update');
            Route::post('{vehicle}/photo', 'photo')->name('photo');
            Route::get('{vehicle}/photo', 'showPhoto')->name('photo.show');
            Route::post('{vehicle}/assign', 'assign')->name('assign');
            Route::put('{vehicle}/plan', 'setPlan')->name('plan');
            Route::post('{vehicle}/logs', 'storeLog')->name('logs.store');
            Route::post('{vehicle}/leases', 'storeLease')->middleware('can:finance.manage')->name('leases.store');
        });

        // Événements terrain des livreurs (panne, accident, contrôle…)
        Route::middleware('can:field_events.manage')->prefix('field-events')->name('field-events.')->controller(FieldEventController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('counts', 'counts')->name('counts');
            Route::get('stats', 'stats')->name('stats');
            Route::get('{event}', 'show')->whereNumber('event')->name('show');
            Route::post('{event}/take', 'take')->name('take');
            Route::post('{event}/resolve', 'resolve')->name('resolve');
            Route::post('{event}/reopen', 'reopen')->name('reopen');
            Route::post('{event}/messages', 'message')->name('messages');
            Route::get('{event}/candidates', 'candidates')->name('candidates');
            Route::post('{event}/reassign', 'reassign')->name('reassign');
            Route::post('{event}/release', 'release')->name('release');
            Route::post('{event}/notify-clients', 'notifyClients')->name('notify-clients');
            Route::get('{event}/files/{file}', 'file')->name('files');
        });

        // Atelier : pannes confiées aux mécaniciens
        Route::middleware('can:repairs.manage')->prefix('repairs')->name('repairs.')->controller(RepairController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('mechanics', 'mechanics')->name('mechanics');
            Route::get('{repair}', 'show')->whereNumber('repair')->name('show');
            Route::post('{repair}/assign', 'assign')->name('assign');
            Route::post('{repair}/cancel', 'cancel')->name('cancel');
            Route::get('{repair}/files/{file}', 'file')->name('files');
            Route::get('{repair}/receipts/{purchase}', 'receipt')->name('receipts');
        });
        Route::get('repairs/counts', [RepairController::class, 'counts'])->middleware('permission:repairs.manage|repairs.purchases')->name('repairs.counts');
        // Achats de pièces sur place : accord de l'administrateur
        Route::middleware('can:repairs.purchases')->prefix('repair-purchases')->name('repair-purchases.')->controller(RepairController::class)->group(function () {
            Route::get('/', 'purchases')->name('index');
            Route::post('{purchase}/decide', 'decidePurchase')->name('decide');
        });

        // Magasin : pièces, consommables, équipements (moyens généraux)
        Route::middleware('can:supplies.manage')->prefix('supplies')->name('supplies.')->controller(SupplyController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('movements', 'movements')->name('movements');
            Route::get('holders', 'holders')->name('holders');
            Route::get('movements/{supplyMovement}/receipt', 'receipt')->name('movements.receipt');
            Route::patch('{supplyItem}', 'update')->name('update');
            Route::post('{supplyItem}/movements', 'move')->name('move');
            Route::post('{supplyItem}/handover', 'handOver')->name('handover');
            Route::post('{supplyItem}/return', 'takeBack')->name('return');
        });

        // Bons de retour groupés par marchand (droits vérifiés dans le contrôleur)
        Route::get('return-slips', [ReturnSlipController::class, 'index'])->name('return-slips.index');
        Route::get('return-slips/count', [ReturnSlipController::class, 'count'])->name('return-slips.count');
        // Confier à un livreur les colis à rendre d'un client, sans bon (la remise se fait par QR code)
        Route::post('return-slips/assign', [ReturnSlipController::class, 'assign'])->name('return-slips.assign');
        Route::post('return-slips', [ReturnSlipController::class, 'store'])->name('return-slips.store');
        Route::get('return-slips/{returnSlip}', [ReturnSlipController::class, 'show'])->name('return-slips.show');
        Route::post('return-slips/{returnSlip}/hand-over', [ReturnSlipController::class, 'handOver'])->middleware('throttle:30,1')->name('return-slips.hand-over');
        Route::post('return-slips/{returnSlip}/cancel', [ReturnSlipController::class, 'cancel'])->name('return-slips.cancel');
        Route::get('return-slips/{returnSlip}/proof/{kind}', [ReturnSlipController::class, 'proof'])->whereIn('kind', ['signature', 'photo', 'photo-original'])->name('return-slips.proof');
        // Décharges signées à rendre aux clients (distribution, MAD), sur un bon de remise (droits vérifiés dans le contrôleur)
        Route::get('discharge-slips', [DischargeSlipController::class, 'index'])->name('discharge-slips.index');
        Route::post('discharge-slips', [DischargeSlipController::class, 'store'])->name('discharge-slips.store');
        Route::get('discharge-slips/{dischargeSlip}', [DischargeSlipController::class, 'show'])->name('discharge-slips.show');
        Route::post('discharge-slips/{dischargeSlip}/hand-over', [DischargeSlipController::class, 'handOver'])->middleware('throttle:30,1')->name('discharge-slips.hand-over');
        Route::post('discharge-slips/{dischargeSlip}/cancel', [DischargeSlipController::class, 'cancel'])->name('discharge-slips.cancel');
        Route::get('discharge-slips/{dischargeSlip}/proof/{kind}', [DischargeSlipController::class, 'proof'])->whereIn('kind', ['signature', 'photo'])->name('discharge-slips.proof');
        // Remises au client confirmées par lui : bandeau du client, remises à vérifier par l'agence (droits vérifiés dans le contrôleur)
        Route::get('return-handovers/mine', [ReturnHandoverController::class, 'mine'])->name('return-handovers.mine');
        Route::get('return-handovers/review', [ReturnHandoverController::class, 'review'])->name('return-handovers.review');
        Route::post('return-handovers/{returnHandover}/confirm', [ReturnHandoverController::class, 'confirm'])->middleware('throttle:30,1')->name('return-handovers.confirm');
        Route::post('return-handovers/{returnHandover}/dispute', [ReturnHandoverController::class, 'dispute'])->middleware('throttle:30,1')->name('return-handovers.dispute');
        Route::post('return-handovers/{returnHandover}/resolve', [ReturnHandoverController::class, 'resolve'])->name('return-handovers.resolve');
        Route::get('return-handovers/{returnHandover}/proof/{kind}', [ReturnHandoverController::class, 'proof'])->whereIn('kind', ['signature', 'photo'])->name('return-handovers.proof');

        // Colis chez les livreurs (droits vérifiés dans le contrôleur)
        Route::get('parcels/held', [ParcelController::class, 'index'])->name('parcels.held');
        Route::get('parcels/held/counts', [ParcelController::class, 'counts'])->name('parcels.held.counts');
        Route::get('couriers/{courier}/parcels', [ParcelController::class, 'parcels'])->name('couriers.parcels');
        Route::post('couriers/{courier}/parcels/receive', [ParcelController::class, 'receive'])->name('couriers.parcels.receive');

        // Journal des messages WhatsApp et SMS
        Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
        Route::post('messages/{message}/retry', [MessageController::class, 'retry'])->name('messages.retry');
        // Messages : une conversation par numéro (reçus sur le WhatsApp de l'entreprise, et tout ce qui est envoyé)
        Route::controller(InboxController::class)->prefix('inbox')->name('inbox.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('summary', 'summary')->name('summary');
            Route::get('{phone}', 'show')->where('phone', '\\+?[0-9]{6,20}')->name('show');
            Route::post('{phone}/reply', 'reply')->where('phone', '\\+?[0-9]{6,20}')->middleware('throttle:60,1')->name('reply');
        });

        // Connexion en un clic d'une application (gérant) et demandes d'ouverture de compte (équipe)
        Route::post('connect/authorize', [ConnectController::class, 'authorize'])->middleware('throttle:20,1')->name('connect.authorize');
        Route::get('connect-requests', [ConnectController::class, 'requests'])->name('connect-requests.index');
        Route::post('connect-requests/{connectRequest}/accept', [ConnectController::class, 'accept'])->name('connect-requests.accept');
        Route::post('connect-requests/{connectRequest}/decline', [ConnectController::class, 'decline'])->name('connect-requests.decline');

        // Marchands
        Route::apiResource('merchants', MerchantController::class)->except('destroy');
        // Comptes du client (équipe, ou le client lui-même)
        Route::get('merchants/{merchant}/users', [MerchantAccountController::class, 'index'])->name('merchants.users.index');
        Route::post('merchants/{merchant}/users', [MerchantAccountController::class, 'store'])->name('merchants.users.store');
        Route::patch('merchants/{merchant}/users/{user}', [MerchantAccountController::class, 'update'])->name('merchants.users.update');
        // Départements du client (distribution, MAD)
        Route::controller(DepartmentController::class)->group(function () {
            Route::get('merchant/departments', 'mine')->name('merchant.departments');
            Route::get('merchants/{merchant}/departments', 'index')->name('merchants.departments.index');
            Route::post('merchants/{merchant}/departments', 'store')->name('merchants.departments.store');
            Route::get('merchants/{merchant}/departments/stats', 'stats')->name('merchants.departments.stats');
            Route::put('merchants/{merchant}/department-settings', 'updateSettings')->name('merchants.department-settings');
            Route::put('merchants/{merchant}/users/{user}/departments', 'updateUser')->name('merchants.users.departments');
            Route::put('departments/{department}', 'update')->name('departments.update');
            Route::delete('departments/{department}', 'destroy')->name('departments.destroy');
        });
        // Annuaire des destinations (partagé par tous les clients)
        // Secteurs d'activité de l'annuaire (noms dans le corps : accents, virgules, barres obliques)
        Route::controller(DestinationSectorController::class)->group(function () {
            Route::get('destination-sectors', 'index')->name('destination-sectors.index');
            Route::post('destination-sectors', 'store')->name('destination-sectors.store');
            Route::post('destination-sectors/rename', 'rename')->name('destination-sectors.rename');
            Route::post('destination-sectors/remove', 'destroy')->name('destination-sectors.destroy');
        });
        Route::controller(DestinationController::class)->group(function () {
            Route::get('destinations/suggest', 'suggest')->middleware('throttle:120,1')->name('destinations.suggest');
            Route::post('destinations/import', 'import')->middleware('throttle:10,1')->name('destinations.import');
            Route::get('destinations', 'index')->name('destinations.index');
            Route::post('destinations', 'store')->name('destinations.store');
            Route::get('destinations/{destination}', 'show')->name('destinations.show');
            Route::put('destinations/{destination}', 'update')->name('destinations.update');
            Route::delete('destinations/{destination}', 'destroy')->name('destinations.destroy');
            Route::post('destinations/{destination}/merge', 'merge')->name('destinations.merge');
            Route::post('destinations/{destination}/location', 'locate')->name('destinations.locate');
            Route::delete('destinations/{destination}/location', 'unlocate')->name('destinations.unlocate');
            Route::delete('destinations/{destination}/locations/{location}', 'forgetLocation')->name('destinations.locations.destroy');
            Route::post('orders/{order}/locate', 'locateOrder')->middleware('throttle:30,1')->name('orders.locate');
        });
        Route::controller(DepartmentSlipController::class)->group(function () {
            Route::get('departments/{department}/slip', 'show')->name('departments.slip');
            Route::post('departments/{department}/slips', 'sign')->name('departments.slips.store');
            Route::get('department-slips/{departmentSlip}/signature', 'signature')->name('department-slips.signature');
        });
        Route::put('merchants/{merchant}/pickup-location', [MerchantLocationController::class, 'update'])->name('merchants.pickup-location');
        Route::get('merchant/pickup-location', [MerchantLocationController::class, 'mine'])->name('merchant.pickup-location');
        // Statistiques de l'e-commerçant (son application)
        Route::get('merchant/stats', [StatisticsController::class, 'merchant'])->middleware('can:orders.view')->name('merchant.stats');
        // Espace client : forfait du mois, factures à payer, livreurs MAD
        Route::get('merchant/space', ClientSpaceController::class)->name('merchant.space');

        // Notation des livreurs
        Route::controller(CourierRatingController::class)->group(function () {
            Route::get('ratings/criteria', 'criteria')->name('ratings.criteria');
            Route::get('orders/{order}/rating', 'showForOrder')->name('orders.rating.show');
            Route::post('orders/{order}/rating', 'rateOrder')->name('orders.rating.store');
            Route::get('orders/{order}/ratings', 'orderRatings')->name('orders.ratings');
            Route::get('merchant/ratings/pending', 'pending')->name('merchant.ratings.pending');
            Route::post('merchant/couriers/{courier}/rating', 'rateMadCourier')->name('merchant.couriers.rating');
            Route::get('merchant/courier-preferences', 'preferences')->name('merchant.courier-preferences');
            Route::put('merchant/courier-preferences/{courier}', 'setPreference')->name('merchant.courier-preferences.update');
            Route::get('courier-quality', 'quality')->name('courier-quality');
            Route::get('couriers/{courier}/score', 'courier')->name('couriers.score');
            Route::post('couriers/{courier}/ratings', 'rateByTeam')->name('couriers.ratings.store');
            Route::post('courier-ratings/{rating}/neutralize', 'neutralize')->name('courier-ratings.neutralize');
            Route::post('courier-ratings/{rating}/restore', 'restore')->name('courier-ratings.restore');
            Route::get('courier/rating', 'mine')->name('courier.rating');
        });
        Route::put('merchant/pickup-location', [MerchantLocationController::class, 'updateMine'])->name('merchant.pickup-location.update');
        // Lien Google Maps collé → coordonnées
        Route::post('geo/link', [MerchantLocationController::class, 'resolveLink'])->middleware('throttle:20,1')->name('geo.link');
        Route::get('merchants/{merchant}/notifications', [MerchantNotificationController::class, 'show'])->name('merchants.notifications');
        Route::put('merchants/{merchant}/notifications', [MerchantNotificationController::class, 'update'])->name('merchants.notifications.update');
        // Moyens de paiement du marchand : lui (propriétaire du compte) et la caisse, qui les vérifie
        Route::controller(MerchantPaymentMethodController::class)->group(function () {
            Route::get('merchants/{merchant}/payment-methods', 'index')->name('merchants.payment-methods.index');
            Route::post('merchants/{merchant}/payment-methods', 'store')->name('merchants.payment-methods.store');
            Route::post('merchant-payment-methods/{method}', 'update')->name('merchant-payment-methods.update');
            Route::delete('merchant-payment-methods/{method}', 'destroy')->name('merchant-payment-methods.destroy');
            Route::post('merchant-payment-methods/{method}/preferred', 'prefer')->name('merchant-payment-methods.prefer');
            Route::post('merchant-payment-methods/{method}/verify', 'verify')->name('merchant-payment-methods.verify');
            Route::post('merchant-payment-methods/{method}/reject', 'reject')->name('merchant-payment-methods.reject');
            Route::get('merchant-payment-methods/{method}/qr', 'qr')->name('merchant-payment-methods.qr');
        });

        // Planning des livreurs : qui ramasse ou livre où et quand, absences
        Route::middleware('can:planning.manage')->controller(PlanningController::class)->group(function () {
            Route::get('planning', 'show')->name('planning.show');
            Route::post('planning/pause', 'pause')->name('planning.pause');
            Route::post('planning/rules', 'storeRule')->name('planning.rules.store');
            Route::put('planning/rules/{rule}', 'updateRule')->name('planning.rules.update');
            Route::delete('planning/rules/{rule}', 'destroyRule')->name('planning.rules.destroy');
            Route::post('planning/absences', 'storeAbsence')->name('planning.absences.store');
            Route::delete('planning/absences/{absence}', 'destroyAbsence')->name('planning.absences.destroy');
        });

        // Livreurs (gestion par le personnel)
        // Activité des livreurs : suivi du jour de l'équipe, missions du jour d'un livreur
        Route::get('couriers/activity', [CourierActivityController::class, 'index'])->middleware('can:orders.dispatch')->name('couriers.activity');
        Route::get('couriers/{courier}/activity', [CourierActivityController::class, 'show'])->middleware('can:orders.dispatch')->whereNumber('courier')->name('couriers.activity.show');
        // Messages aux clients : WhatsApp ou non par étape, choix verrouillés ou non
        Route::get('company/merchant-messages', [MerchantMessagesController::class, 'show'])->middleware('can:settings.manage')->name('company.merchant-messages');
        Route::put('company/merchant-messages', [MerchantMessagesController::class, 'update'])->middleware('can:settings.manage')->name('company.merchant-messages.update');
        Route::post('company/merchant-messages/apply-all', [MerchantMessagesController::class, 'applyToAll'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('company.merchant-messages.apply-all');
        Route::get('couriers/directory', [CourierDirectoryController::class, 'index'])->middleware('permission:orders.dispatch|couriers.manage|ratings.manage')->name('couriers.directory');
        Route::get('couriers/{courier}/profile', [CourierDirectoryController::class, 'show'])->middleware('permission:orders.dispatch|couriers.manage|ratings.manage')->whereNumber('courier')->name('couriers.profile');
        Route::get('couriers/map', [CourierController::class, 'map'])->middleware('can:orders.dispatch')->name('couriers.map');
        // Pointages des livreurs : écran du jour, pointage manuel avec motif, annulation
        Route::middleware('can:orders.dispatch')->controller(ShiftController::class)->group(function () {
            Route::get('shifts', 'index')->name('shifts.index');
            Route::post('couriers/{courier}/shift', 'manual')->whereNumber('courier')->name('couriers.shift');
            Route::delete('courier-shifts/{shift}', 'destroy')->name('courier-shifts.destroy');
        });
        Route::get('couriers/availability', [CourierAvailabilityController::class, 'index'])->middleware('can:orders.dispatch')->name('couriers.availability');
        Route::get('couriers/{courier}/availability', [CourierAvailabilityController::class, 'show'])->middleware('can:orders.dispatch')->name('couriers.availability.show');
        Route::post('couriers/{courier}/pickup-mission', [CourierAvailabilityController::class, 'pickupMission'])->middleware('can:orders.dispatch')->name('couriers.pickup-mission');
        Route::get('couriers/{courier}/track', [CourierController::class, 'track'])->middleware('can:orders.dispatch')->name('couriers.track');
        Route::get('couriers', [CourierController::class, 'index'])->middleware('permission:orders.dispatch|couriers.manage|fleet.manage|planning.manage|pay.manage')->name('couriers.index');
        Route::get('couriers/{courier}', [CourierController::class, 'show'])->middleware('permission:orders.dispatch|couriers.manage|fleet.manage|planning.manage|pay.manage')->name('couriers.show');
        Route::patch('couriers/{courier}', [CourierController::class, 'update'])->middleware('can:couriers.manage')->name('couriers.update');
        // Photo du livreur et photo de sa pièce d'identité
        Route::prefix('couriers/{courier}/files/{kind}')->name('couriers.files.')->whereIn('kind', array_keys(CourierFileController::KINDS))->controller(CourierFileController::class)->group(function () {
            Route::get('/', 'show')->middleware('permission:orders.dispatch|couriers.manage|fleet.manage|planning.manage|pay.manage')->name('show');
            Route::post('/', 'store')->middleware(['can:couriers.manage', 'throttle:30,1'])->name('store');
            Route::delete('/', 'destroy')->middleware('can:couriers.manage')->name('destroy');
        });

        // Journée de livraison : état (dispatch, marchands), fermeture et réouverture (dispatch)
        Route::get('delivery-day', [DeliveryDayController::class, 'show'])->name('delivery-day.show');
        Route::post('delivery-day/close', [DeliveryDayController::class, 'close'])->name('delivery-day.close');
        Route::post('delivery-day/reopen', [DeliveryDayController::class, 'reopen'])->name('delivery-day.reopen');
        Route::get('delivery-day/advice', [DeliveryDayController::class, 'advice'])->name('delivery-day.advice');
        Route::post('delivery-day/advice/dismiss', [DeliveryDayController::class, 'dismissAdvice'])->name('delivery-day.advice.dismiss');

        // Courses
        Route::get('orders/import/template', [OrderImportController::class, 'template'])->name('orders.import.template');
        Route::post('orders/import', [OrderImportController::class, 'store'])->middleware('throttle:20,1')->name('orders.import');
        Route::post('orders/bulk-assign', [OrderActionController::class, 'bulkAssign'])->name('orders.bulk-assign');
        Route::post('orders/bulk-unassign', [OrderActionController::class, 'bulkUnassign'])->name('orders.bulk-unassign');
        Route::post('orders/bulk-confirm', [OrderActionController::class, 'bulkConfirm'])->name('orders.bulk-confirm');
        // Courses non traitées : nouvelle date ou annulation de plusieurs courses
        Route::post('orders/bulk-reschedule', [OrderActionController::class, 'bulkReschedule'])->name('orders.bulk-reschedule');
        Route::post('orders/bulk-cancel', [OrderActionController::class, 'bulkCancel'])->name('orders.bulk-cancel');
        // Sélection de la liste : même jour, même créneau ou même lieu de livraison
        Route::post('orders/bulk-edit', [OrderActionController::class, 'bulkEdit'])->name('orders.bulk-edit');
        // Avant la ressource : « counts » n'est pas un identifiant de course
        Route::get('orders/counts', [OrderController::class, 'counts'])->name('orders.counts');
        // Courses non traitées (jour dépassé, plus dans la règle de l'activité) regroupées par date, livreur ou client
        Route::post('orders/picked-late/decide', [PickedLateController::class, 'decide'])->name('orders.picked-late.decide');
        Route::get('orders/untreated-groups', [OrderController::class, 'untreatedGroups'])->name('orders.untreated-groups');
        Route::get('orders/pickup-groups', [OrderController::class, 'pickupGroups'])->name('orders.pickup-groups');
        // À reporter : colis pas ramassés dont la date de livraison est passée
        Route::get('orders/to-reschedule', [RescheduleController::class, 'index'])->name('orders.to-reschedule');
        Route::post('orders/reschedule', [RescheduleController::class, 'setDate'])->middleware('throttle:60,1')->name('orders.reschedule');
        Route::post('reschedule-requests', [RescheduleController::class, 'ask'])->middleware('throttle:30,1')->name('reschedule-requests.store');
        Route::post('reschedule-requests/{rescheduleRequest}/remind', [RescheduleController::class, 'remind'])->middleware('throttle:30,1')->name('reschedule-requests.remind');
        // Aide à la saisie : analyse d'un message collé, doublons du jour
        Route::post('orders/parse-message', [OrderDraftController::class, 'parse'])->middleware('throttle:30,1')->name('orders.parse-message');
        Route::get('orders/duplicates', [OrderDraftController::class, 'duplicates'])->name('orders.duplicates');
        Route::apiResource('orders', OrderController::class)->except('destroy');
        Route::post('orders/{order}/edit-preview', [OrderController::class, 'previewUpdate'])->middleware('throttle:120,1')->name('orders.edit-preview');
        Route::post('orders/{order}/status', [OrderActionController::class, 'transition'])->name('orders.transition');
        Route::post('orders/{order}/assign', [OrderActionController::class, 'assign'])->name('orders.assign');
        Route::post('orders/{order}/unassign', [OrderActionController::class, 'unassign'])->name('orders.unassign');
        Route::post('orders/{order}/decision', [OrderActionController::class, 'decide'])->name('orders.decision');
        // Report ou retour signalé par le livreur, à valider par l'équipe ou le client
        Route::post('orders/{order}/proposal/approve', [OrderProposalController::class, 'approve'])->name('orders.proposal.approve');
        Route::post('orders/{order}/proposal/reject', [OrderProposalController::class, 'reject'])->name('orders.proposal.reject');
        Route::post('orders/{order}/approval', [OrderActionController::class, 'approval'])->name('orders.approval');
        Route::post('orders/{order}/follow-up', [OrderActionController::class, 'followUp'])->name('orders.follow-up');
        Route::post('orders/{order}/renew', [OrderActionController::class, 'renew'])->name('orders.renew');
        Route::post('orders/{order}/lost', [OrderActionController::class, 'declareLost'])->name('orders.lost');
        Route::post('orders/{order}/notes', [OrderActionController::class, 'note'])->name('orders.notes');
        Route::post('orders/{order}/verify-delivery-code', [OrderActionController::class, 'verifyDeliveryCode'])->name('orders.verify-delivery-code');
        Route::post('orders/{order}/return-request', [OrderActionController::class, 'requestReturn'])->name('orders.return-request');
        // Colis pas ramassé à sa date : nouvelle date choisie dans l'application e-commerçant
        Route::post('orders/{order}/reschedule-date', [RescheduleController::class, 'choose'])->middleware('throttle:30,1')->name('orders.reschedule-date');
        Route::post('orders/{order}/attachments', [OrderActionController::class, 'storeAttachment'])->name('orders.attachments.store');
        Route::get('orders/{order}/messages', [MessageController::class, 'forOrder'])->name('orders.messages');
        Route::get('orders/{order}/courier-messages', [CourierMessageController::class, 'index'])->name('orders.courier-messages.index');
        Route::post('orders/{order}/courier-messages', [CourierMessageController::class, 'store'])->middleware('throttle:60,1')->name('orders.courier-messages.store');
        Route::post('orders/{order}/expenses', [OrderExpenseController::class, 'store'])->name('orders.expenses.store');
        Route::post('orders/{order}/expenses/{expense}/approve', [OrderExpenseController::class, 'approve'])->name('orders.expenses.approve');
        Route::post('orders/{order}/expenses/{expense}/cancel', [OrderExpenseController::class, 'cancel'])->name('orders.expenses.cancel');
        Route::get('orders/{order}/attachments/{attachment}', [OrderActionController::class, 'showAttachment'])->name('orders.attachments.show');

        // Clés de l'API publique et webhooks sortants : le marchand pour lui-même, l'administration pour un marchand
        Route::get('api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
        Route::post('api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
        Route::delete('api-keys/{apiKey}', [ApiKeyController::class, 'destroy'])->name('api-keys.destroy');

        Route::apiResource('webhooks', WebhookController::class)->except('show');
        Route::post('webhooks/{webhook}/secret', [WebhookController::class, 'rotateSecret'])->name('webhooks.secret');
        Route::post('webhooks/{webhook}/test', [WebhookController::class, 'test'])->middleware('throttle:10,1')->name('webhooks.test');
        Route::get('webhooks/{webhook}/deliveries', [WebhookController::class, 'deliveries'])->name('webhooks.deliveries');
        Route::post('webhook-deliveries/{delivery}/redeliver', [WebhookController::class, 'redeliver'])->middleware('throttle:30,1')->name('webhook-deliveries.redeliver');

        // Produits : catalogue de la boutique ou stock en entrepôt (droits vérifiés par ProductPolicy)
        Route::apiResource('products', ProductController::class);
        Route::post('products/{product}/photo', [ProductPhotoController::class, 'store'])->middleware('throttle:30,1')->name('products.photo.store');
        Route::delete('products/{product}/photo', [ProductPhotoController::class, 'destroy'])->name('products.photo.destroy');
        // Réglages de la page de commande du marchand
        Route::get('shop', [MerchantShopController::class, 'show'])->name('shop.show');
        Route::patch('shop', [MerchantShopController::class, 'update'])->name('shop.update');
        Route::get('stock/movements', [StockMovementController::class, 'index'])->name('stock.movements.index');
        Route::post('stock/movements', [StockMovementController::class, 'store'])->name('stock.movements.store');
        Route::apiResource('storage-contracts', StorageContractController::class)->except('show');

        // Formules de facturation des clients (distribution, MAD) et leurs tarifs
        // Tous les contrats (Distribution › Contrats)
        Route::get('billing-plans', [BillingPlanController::class, 'all'])->name('billing-plans.index');
        Route::get('merchants/{merchant}/billing-plans', [BillingPlanController::class, 'index'])->name('merchants.billing-plans.index');
        Route::post('merchants/{merchant}/billing-plans', [BillingPlanController::class, 'store'])->middleware('sensitive')->name('merchants.billing-plans.store');
        Route::patch('billing-plans/{billingPlan}', [BillingPlanController::class, 'update'])->middleware('sensitive')->name('billing-plans.update');
        Route::delete('billing-plans/{billingPlan}', [BillingPlanController::class, 'destroy'])->middleware('sensitive')->name('billing-plans.destroy');
        // Papiers des contrats (contrat signé, avenant…) : distribution et MAD, stockage, location de véhicule
        Route::controller(ContractDocumentController::class)->group(function () {
            Route::get('contracts/{type}/{id}/documents', 'index')->whereIn('type', ['billing_plan', 'storage', 'lease'])->whereNumber('id')->name('contracts.documents.index');
            Route::post('contracts/{type}/{id}/documents', 'store')->whereIn('type', ['billing_plan', 'storage', 'lease'])->whereNumber('id')->middleware('throttle:30,1')->name('contracts.documents.store');
            Route::get('contract-documents/{document}/file', 'file')->name('contract-documents.file');
            Route::delete('contract-documents/{document}', 'destroy')->name('contract-documents.destroy');
        });
        // Parcours des livreurs en MAD (routine du matin avant d'arriver chez le client) : équipe et client
        Route::controller(RoutineController::class)->group(function () {
            Route::get('routines/contracts', 'contracts')->name('routines.contracts');
            Route::get('billing-plans/{billingPlan}/routines', 'index')->name('billing-plans.routines.index');
            Route::post('billing-plans/{billingPlan}/routines', 'store')->name('billing-plans.routines.store');
            Route::put('routines/{routine}', 'update')->name('routines.update');
            Route::delete('routines/{routine}', 'destroy')->name('routines.destroy');
            Route::get('routine-places', 'places')->middleware('throttle:120,1')->name('routine-places');
            Route::get('merchant/routines', 'mine')->name('merchant.routines');
            Route::post('merchant/routines', 'storeMine')->name('merchant.routines.store');
            Route::put('merchant/routines/{routine}', 'updateMine')->name('merchant.routines.update');
            Route::delete('merchant/routines/{routine}', 'destroyMine')->name('merchant.routines.destroy');
        });
        Route::controller(ClientRateController::class)->middleware('sensitive')->group(function () {
            Route::get('client-rates/clients', 'clients')->name('client-rates.clients');
            Route::get('distribution-rates', 'distribution')->name('distribution-rates.index');
            Route::put('distribution-rates', 'updateDistribution')->name('distribution-rates.update');
            Route::get('interior-rates', 'interior')->name('interior-rates.index');
            Route::post('interior-rates', 'storeInterior')->name('interior-rates.store');
            Route::get('interior-rates/template', 'interiorTemplate')->name('interior-rates.template');
            Route::post('interior-rates/import', 'importInterior')->middleware('throttle:20,1')->name('interior-rates.import');
            Route::patch('interior-rates/{interiorRate}', 'updateInterior')->name('interior-rates.update');
            Route::delete('interior-rates/{interiorRate}', 'destroyInterior')->name('interior-rates.destroy');
        });

        // Chiffre d'affaires par activité (e-commerce, distribution, MAD)
        Route::get('revenue', RevenueController::class)->name('revenue');

        // Factures du mois des clients sous formule
        // Suppléments des clients sous contrat (facture du mois)
        Route::get('client-supplements', [ClientSupplementController::class, 'index'])->name('client-supplements.index');
        Route::post('client-supplements', [ClientSupplementController::class, 'store'])->name('client-supplements.store');
        Route::patch('client-supplements/{clientSupplement}', [ClientSupplementController::class, 'update'])->name('client-supplements.update');
        Route::delete('client-supplements/{clientSupplement}', [ClientSupplementController::class, 'destroy'])->name('client-supplements.destroy');
        Route::prefix('client-invoices')->name('client-invoices.')->controller(ClientInvoiceController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('generate', 'generate')->middleware('throttle:20,1')->name('generate');
            Route::get('{clientInvoice}', 'show')->whereNumber('clientInvoice')->name('show');
            Route::get('{clientInvoice}/export', 'export')->whereNumber('clientInvoice')->name('export');
            Route::post('{clientInvoice}/refresh', 'refresh')->name('refresh');
            Route::post('{clientInvoice}/lines', 'addLine')->name('lines.store');
            Route::delete('{clientInvoice}/lines/{line}', 'removeLine')->whereNumber('line')->name('lines.destroy');
            Route::post('{clientInvoice}/issue', 'issue')->name('issue');
            Route::post('{clientInvoice}/payments', 'pay')->name('payments.store');
            Route::post('{clientInvoice}/void', 'void')->name('void');
            Route::post('{clientInvoice}/credit-notes', 'creditNote')->name('credit-notes.store');
            Route::post('{clientInvoice}/certify', 'certify')->middleware('throttle:20,1')->name('certify');
        });

        Route::get('reports/summary', [ReportController::class, 'summary'])->name('reports.summary');
        // Point du jour ou de la période (page Courses, tableau de bord) : montants pour qui voit la caisse
        Route::get('reports/day', [ReportController::class, 'day'])->middleware('can:orders.dispatch')->name('reports.day');
        // Réglages qui manquent pour l'assignation automatique (bandeau de la page Courses)
        Route::get('reports/auto-assign-checks', [ReportController::class, 'autoAssignChecks'])->middleware('can:settings.manage')->name('reports.auto-assign-checks');
        // « À faire maintenant » du tableau de bord : lots, MAD sans livreur, factures à émettre
        Route::get('reports/todo', [ReportController::class, 'todo'])->middleware('can:orders.dispatch')->name('reports.todo');

        // Statistiques de l'entreprise (back-office)
        Route::prefix('stats')->name('stats.')->middleware('can:orders.view')->controller(StatisticsController::class)->group(function () {
            Route::get('overview', 'overview')->name('overview');
            Route::get('deliveries', 'deliveries')->name('deliveries');
            Route::get('couriers', 'couriers')->name('couriers');
            Route::get('merchants', 'merchants')->name('merchants');
            Route::get('zones', 'zones')->name('zones');
            Route::get('finances', 'finances')->name('finances');
            // Rentabilité (clients, zones, livreurs, contrats) ; objectifs et tendances sur 13 mois
            Route::get('profitability', 'profitability')->name('profitability');
            Route::get('performance', 'performance')->name('performance');
            // Délais, échecs, distribution, historique des courses non traitées
            Route::get('quality', 'quality')->name('quality');
            // Clients (fidélité, baisse, 80/20, paiements) et analyse croisée
            Route::get('clients', 'clients')->name('clients');
            Route::get('pivot', 'pivot')->name('pivot');
        });
        // Statistiques de direction : les activités côte à côte, points à décider
        Route::get('stats/direction', [StatisticsController::class, 'direction'])->middleware('can:direction.view')->name('stats.direction');
        Route::get('stats/direction/forecast', [StatisticsController::class, 'directionForecast'])->middleware('can:direction.view')->name('stats.direction.forecast');
        Route::get('stats/direction/simulator', [StatisticsController::class, 'directionSimulator'])->middleware('can:direction.view')->name('stats.direction.simulator');
        Route::get('stats/direction/questions', [StatisticsController::class, 'directionQuestions'])->middleware('can:direction.ask')->name('stats.direction.questions');
        Route::post('stats/direction/questions', [StatisticsController::class, 'askDirectionQuestion'])->middleware(['can:direction.ask', 'throttle:30,1'])->name('stats.direction.questions.ask');
        Route::get('stats/direction/objectives', [StatisticsController::class, 'directionObjectives'])->middleware('can:direction.view')->name('stats.direction.objectives');
        Route::put('stats/direction/objectives', [StatisticsController::class, 'saveDirectionObjectives'])->middleware('can:direction.view')->name('stats.direction.objectives.save');
        Route::get('stats/direction/teams', [StatisticsController::class, 'directionTeams'])->middleware('can:direction.view')->name('stats.direction.teams');
        Route::get('stats/direction/{activity}', [StatisticsController::class, 'directionActivity'])->whereIn('activity', ['ecommerce', 'distribution', 'mad'])
            ->middleware('can:direction.view')->name('stats.direction.activity');
        // Intégrations : Excel, lien Google Sheets, point par e-mail ; rapports mensuels des clients
        Route::get('stats/export', [StatsIntegrationController::class, 'export'])->middleware('throttle:20,1')->name('stats.export');
        Route::get('stats/export/options', [StatsIntegrationController::class, 'exportOptions'])->name('stats.export.options');
        Route::post('stats/export/templates', [StatsIntegrationController::class, 'saveExportTemplate'])->name('stats.export.templates.store');
        Route::delete('stats/export/templates/{template}', [StatsIntegrationController::class, 'deleteExportTemplate'])->name('stats.export.templates.destroy');
        Route::put('stats/export/templates/{template}/schedule', [StatsIntegrationController::class, 'scheduleExportTemplate'])->name('stats.export.templates.schedule');
        Route::get('stats/alerts', [StatsIntegrationController::class, 'alerts'])->name('stats.alerts');
        Route::put('stats/alerts', [StatsIntegrationController::class, 'saveAlerts'])->name('stats.alerts.save');
        Route::post('stats/export/send', [StatsIntegrationController::class, 'sendExport'])->middleware('throttle:5,1')->name('stats.export.send');
        Route::get('stats/feed-link', [StatsIntegrationController::class, 'feedLink'])->name('stats.feed-link');
        Route::post('stats/feed-link', [StatsIntegrationController::class, 'regenerateFeed'])->name('stats.feed-link.regenerate');
        Route::delete('stats/feed-link', [StatsIntegrationController::class, 'disableFeed'])->name('stats.feed-link.disable');
        Route::post('stats/test-email', [StatsIntegrationController::class, 'testEmail'])->middleware('throttle:5,1')->name('stats.test-email');
        Route::get('client-reports', [ClientReportController::class, 'index'])->name('client-reports.index');
        Route::post('client-reports/generate', [ClientReportController::class, 'generate'])->name('client-reports.generate');
        Route::get('client-reports/{clientReport}', [ClientReportController::class, 'show'])->whereNumber('clientReport')->name('client-reports.show');
        Route::patch('client-reports/{clientReport}', [ClientReportController::class, 'update'])->whereNumber('clientReport')->name('client-reports.update');
        Route::post('client-reports/{clientReport}/send', [ClientReportController::class, 'send'])->whereNumber('clientReport')->name('client-reports.send');
        // Frais fixes (loyer, équipe…) comptés dans la marge nette
        Route::apiResource('fixed-costs', FixedCostController::class)->except(['show']);

        // Caisse et finances (droits vérifiés dans le contrôleur : finance.view / finance.manage)
        Route::prefix('finance')->name('finance.')->controller(CashClosingController::class)->group(function () {
            Route::get('closing', 'show')->name('closing.show');
            Route::post('closing', 'store')->name('closing.store');
            Route::get('closings', 'index')->name('closings.index');
        });
        Route::prefix('finance')->name('finance.')->controller(FinanceController::class)->group(function () {
            Route::get('cash', 'cash')->name('cash');
            Route::get('cash/days', 'cashDays')->name('cash.days');
            Route::get('couriers/{courier}/collections', 'collections')->name('couriers.collections');
            Route::post('collections/{collection}/confirm', 'confirmCollection')->name('collections.confirm');
            Route::post('couriers/{courier}/advances', 'storeAdvance')->name('couriers.advances.store');
            Route::get('couriers/{courier}/earnings', 'earnings')->name('couriers.earnings');
            Route::post('couriers/{courier}/adjustments', 'adjustCourier')->name('couriers.adjustments');
            Route::get('remittances', 'remittances')->name('remittances.index');
            Route::post('remittances', 'storeRemittance')->name('remittances.store');
            Route::post('remittances/batch', 'storeRemittanceBatch')->middleware('throttle:10,1')->name('remittances.batch');
            Route::get('remittances/{remittance}', 'showRemittance')->whereNumber('remittance')->name('remittances.show');
            Route::post('remittances/{remittance}/receipt', 'resendReceipt')->whereNumber('remittance')->middleware('throttle:10,1')->name('remittances.receipt');
            Route::post('remittances/{remittance}/cancel', 'cancelRemittance')->whereNumber('remittance')->name('remittances.cancel');
            Route::post('advances/{advance}/cancel', 'cancelAdvance')->whereNumber('advance')->name('advances.cancel');
            Route::get('journal', 'journal')->name('journal');

            // Comptes et reversements des clients : e-commerce (frais déduits course par course)
            Route::middleware('activity:ecommerce')->group(function () {
                Route::get('merchants', 'merchants')->name('merchants.index');
                Route::get('merchants/{merchant}/ledger', 'ledger')->name('merchants.ledger');
                Route::get('merchants/{merchant}/statement', 'merchantStatement')->name('merchants.statement');
                Route::post('merchants/{merchant}/adjustments', 'adjustMerchant')->name('merchants.adjustments');
                Route::get('payouts', 'payouts')->name('payouts.index');
                Route::post('payouts', 'storePayout')->name('payouts.store');
                Route::post('payouts/batch', 'storePayouts')->name('payouts.batch');
                Route::post('payouts/pay-batch', 'payPayouts')->name('payouts.pay-batch');
                Route::get('payouts/{payout}', 'showPayout')->name('payouts.show');
                Route::post('payouts/{payout}/pay', 'payPayout')->name('payouts.pay');
                Route::post('payouts/{payout}/cancel', 'cancelPayout')->name('payouts.cancel');
            });

            // Paiements des factures (distribution, MAD) : l'argent qui entre en dehors des livreurs
            Route::get('invoice-payments', 'invoicePayments')->name('invoice-payments.index');
            Route::get('courier-payouts', 'courierPayouts')->name('courier-payouts.index');
            Route::post('courier-payouts', 'storeCourierPayout')->name('courier-payouts.store');
            Route::post('courier-payouts/pay-batch', 'payCourierPayouts')->name('courier-payouts.pay-batch');
            Route::get('courier-payouts/{courierPayout}', 'showCourierPayout')->name('courier-payouts.show');
            Route::post('courier-payouts/{courierPayout}/pay', 'payCourierPayout')->name('courier-payouts.pay');
            Route::post('courier-payouts/{courierPayout}/cancel', 'cancelCourierPayout')->name('courier-payouts.cancel');
        });

        // Espace mécanicien
        Route::prefix('mechanic')->name('mechanic.')->middleware('role:mechanic')->group(function () {
            Route::get('repairs', [MechanicController::class, 'repairs'])->name('repairs');
            Route::get('setup', [MechanicController::class, 'setup'])->name('setup');
            Route::patch('status', [MechanicController::class, 'status'])->name('status');
            Route::get('vehicles', [MechanicController::class, 'vehicles'])->name('vehicles');
            Route::get('vehicles/{vehicle}', [MechanicController::class, 'vehicle'])->name('vehicles.show');
            Route::get('supplies', [MechanicController::class, 'supplies'])->name('supplies');
            Route::controller(MechanicRepairController::class)->prefix('repairs/{repair}')->name('repairs.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('accept', 'accept')->name('accept');
                Route::post('decline', 'decline')->name('decline');
                Route::post('depart', 'depart')->name('depart');
                Route::post('arrive', 'arrive')->name('arrive');
                Route::post('start', 'start')->name('start');
                Route::post('photos', 'photos')->middleware('throttle:60,1')->name('photos');
                Route::delete('photos/{file}', 'deletePhoto')->name('photos.destroy');
                Route::post('purchases', 'purchase')->middleware('throttle:30,1')->name('purchases');
                Route::post('close', 'close')->name('close');
                Route::post('messages', 'message')->name('messages');
                Route::get('files/{file}', 'file')->name('files');
                Route::get('event-files/{file}', 'eventFile')->name('event-files');
                Route::get('receipts/{purchase}', 'receipt')->name('receipts');
            });
        });

        // Espace livreur
        Route::prefix('courier')->name('courier.')->middleware('role:courier')->group(function () {
            Route::get('missions', [CourierSpaceController::class, 'missions'])->name('missions');
            Route::post('assignments/{assignment}/accept', [CourierSpaceController::class, 'accept'])->name('assignments.accept');
            Route::post('assignments/{assignment}/refuse', [CourierSpaceController::class, 'refuse'])->name('assignments.refuse');
            Route::patch('status', [CourierSpaceController::class, 'updateStatus'])->name('status');
            // Pointage à son lieu de début (agence, client MAD ou première étape de son parcours)
            Route::get('shift', [CourierShiftController::class, 'show'])->name('shift');
            Route::post('shift', [CourierShiftController::class, 'store'])->middleware('throttle:30,1')->name('shift.store');
            // Tournée : livraisons dans l'ordre (calculé à vol d'oiseau depuis sa position, ou à la main)
            Route::get('route', [CourierRouteController::class, 'show'])->name('route');
            Route::post('route/optimize', [CourierRouteController::class, 'optimize'])->middleware('throttle:30,1')->name('route.optimize');
            Route::put('route', [CourierRouteController::class, 'reorder'])->middleware('throttle:60,1')->name('route.reorder');
            // Actions faites hors connexion, envoyées au retour du réseau
            Route::post('sync', OfflineSyncController::class)->middleware('throttle:120,1')->name('sync');
            Route::get('wallet', [FinanceController::class, 'wallet'])->name('wallet');
            Route::get('messages', [CourierMessageController::class, 'mine'])->name('messages');
            Route::post('messages/{message}/ack', [CourierMessageController::class, 'acknowledge'])->name('messages.ack');
            Route::get('return-slips', [ReturnSlipController::class, 'mine'])->name('return-slips');
            Route::get('discharge-slips', [DischargeSlipController::class, 'mine'])->name('discharge-slips');
            // Remise au client : QR code à lui faire scanner, remise de secours
            Route::post('return-handovers', [ReturnHandoverController::class, 'start'])->middleware('throttle:30,1')->name('return-handovers.start');
            Route::get('return-handovers/{returnHandover}', [ReturnHandoverController::class, 'show'])->name('return-handovers.show');
            Route::post('return-handovers/{returnHandover}/renew', [ReturnHandoverController::class, 'renew'])->middleware('throttle:30,1')->name('return-handovers.renew');
            Route::post('return-handovers/{returnHandover}/cancel', [ReturnHandoverController::class, 'cancel'])->name('return-handovers.cancel');
            Route::post('return-handovers/{returnHandover}/fallback', [ReturnHandoverController::class, 'fallback'])->middleware('throttle:30,1')->name('return-handovers.fallback');
            // Mon véhicule : état des lieux, pleins, papiers
            Route::controller(CourierVehicleController::class)->prefix('vehicle')->name('vehicle.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('checks', 'check')->middleware('throttle:30,1')->name('checks');
                Route::post('fuel', 'fuel')->middleware('throttle:30,1')->name('fuel');
                Route::get('documents/{document}', 'document')->name('document');
            });
            // Événements terrain (panne, accident…) signalés par le livreur
            Route::controller(CourierFieldEventController::class)->prefix('field-events')->name('field-events.')->group(function () {
                Route::get('setup', 'setup')->name('setup');
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
                Route::get('{event}', 'show')->whereNumber('event')->name('show');
                Route::post('{event}/messages', 'message')->name('messages');
                Route::post('{event}/resume', 'resume')->name('resume');
                Route::get('{event}/files/{file}', 'file')->name('files');
            });
        });
    });
});

// Rapports des navigateurs sur la politique de contenu (CSP, mode « signalement seul ») : sans compte, limités
Route::post('csp-report', CspReportController::class)->middleware('throttle:30,1')->name('csp-report');
