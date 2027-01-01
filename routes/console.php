<?php

use App\Models\CourierLocation;
use App\Models\IdempotencyKey;
use App\Models\SecurityEvent;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('reports:send')->everyFiveMinutes()->withoutOverlapping();
// Point de la semaine des administrateurs : vérifié toutes les 15 minutes, envoyé le lundi à 7 h 30 (heure de l'entreprise)
Schedule::command('reports:weekly')->everyFifteenMinutes()->withoutOverlapping();
// Fiches de paie des livreurs à la fin de chaque période (prêtes à payer le matin)
Schedule::command('payroll:close')->dailyAt('00:20')->withoutOverlapping();
// Position des marchands d'après les ramassages des livreurs (rattrapage)
Schedule::command('merchants:locate')->dailyAt('03:10')->withoutOverlapping();
Schedule::command('storage:bill')->monthlyOn(1, '01:10')->withoutOverlapping();
// Factures des clients sous formule (distribution, MAD) : brouillons du mois écoulé, à vérifier puis émettre
Schedule::command('billing:invoice')->monthlyOn(1, '01:30')->withoutOverlapping();
// Facture normalisée (FNE) : factures et avoirs restés à certifier (FNE injoignable)
Schedule::command('fne:retry')->everyTenMinutes()->withoutOverlapping();
// Rappels des factures à payer (clients sous formule)
Schedule::command('billing:remind')->dailyAt('09:10')->withoutOverlapping();
// Délai interne de distribution : alertes risque de retard et retard
Schedule::command('orders:internal-delays')->everyFiveMinutes()->withoutOverlapping();
// Notation des livreurs : note sous le seuil, mauvaises notes répétées (une alerte par semaine au plus)
Schedule::command('couriers:rating-alerts')->dailyAt('08:20')->withoutOverlapping();
// Véhicules : rappels des papiers et de l'entretien, location-vente, dotations carburant de la veille
Schedule::command('vehicles:daily')->dailyAt('06:40')->withoutOverlapping();
// Accès WhatsApp du bouton « Connecter WhatsApp » (60 jours) : relais par la plateforme ou alerte avant l'échéance
Schedule::command('whatsapp:tokens')->dailyAt('08:15')->withoutOverlapping();
// Modèles WhatsApp ajoutés depuis la connexion du numéro : soumis à Meta chaque nuit, état relu
Schedule::command('whatsapp:templates')->dailyAt('04:20')->withoutOverlapping();
// WhatsApp des alertes (QR code) : session relancée si besoin, administrateurs prévenus d'une déconnexion
Schedule::command('whatsapp-qr:watch')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class, WebhookDelivery::class, CourierLocation::class, SecurityEvent::class]])->daily();
// Cloche : anciennes notifications supprimées chaque nuit
Schedule::command('notifications:prune')->dailyAt('03:40')->withoutOverlapping();
Schedule::command('field-reports:remind')->everyMinute()->withoutOverlapping();
// Atelier : propositions de panne sans réponse passées au mécanicien suivant, pannes sans mécanicien reproposées
Schedule::command('repairs:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('parcels:overdue')->everyFifteenMinutes()->withoutOverlapping();
// Argent gardé trop longtemps par un livreur : caisse prévenue, rappel au livreur (une fois par jour)
Schedule::command('cash:held')->hourlyAt(5)->between('7:00', '21:00')->withoutOverlapping();
// Caisse pas clôturée à l'heure choisie par l'entreprise : rappel aux responsables (une fois par jour)
Schedule::command('cash:close-reminder')->everyFifteenMinutes()->withoutOverlapping();
// Courses sans livreur de ramassage ou de livraison au-delà du délai de l'entreprise
Schedule::command('orders:unassigned')->everyMinute()->withoutOverlapping();
// Livreurs libres ou bientôt libres avec des ramassages près d'eux : mission ramassage possible
Schedule::command('couriers:available')->everyMinute()->withoutOverlapping();
// Livreurs qui n'ont pas pointé à leur lieu de début (agence, client MAD ou première étape de leur parcours)
Schedule::command('shifts:missing')->everyFiveMinutes()->between('5:00', '14:00')->withoutOverlapping();
// Colis gardés par le livreur après une mission ramassage : leur livraison lui est confiée le jour prévu
// Planning des livreurs : rattrapage de l'assignation automatique, message du matin
Schedule::command('assignments:auto')->everyFiveMinutes()->withoutOverlapping();
// Livreur injoignable, ramassages pas commencés avant l'heure limite
Schedule::command('assignments:watch')->everyMinute()->withoutOverlapping();
// Colis pas ramassés à leur date : message du soir, WhatsApp de relais, rappel ou report du matin
Schedule::command('orders:reschedule')->everyMinute()->withoutOverlapping();
Schedule::command('couriers:planning-digest')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('parcels:kept-deliveries')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('orders:due-today')->dailyAt('06:50')->withoutOverlapping();
// Statistiques : relevé du soir (courses non traitées…) et alertes du matin
Schedule::command('stats:daily --snapshot')->dailyAt('23:50')->withoutOverlapping();
Schedule::command('stats:daily --alerts')->dailyAt('07:35')->withoutOverlapping();
// Point par e-mail (lundi, 1er du mois) ; le 1er : brouillons des rapports des clients sous contrat
Schedule::command('stats:email weekly')->weeklyOn(1, '07:40')->withoutOverlapping();
Schedule::command('stats:email monthly')->monthlyOn(1, '07:45')->withoutOverlapping();
