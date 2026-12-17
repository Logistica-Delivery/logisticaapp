<?php

namespace App\Enums;

/**
 * Modèles WhatsApp à faire approuver par Meta (catégorie « utility », langue fr).
 * Le texte ci-dessous est celui à soumettre tel quel dans le gestionnaire WhatsApp ;
 * il sert aussi de texte pour le SMS de repli.
 */
enum WhatsAppTemplate: string
{
    case OrderConfirmed = 'course_confirmee';
    case OrderPickedUp = 'colis_recupere';
    case OutForDelivery = 'colis_en_route';
    case OrderDelivered = 'colis_livre';
    case DeliveryIncident = 'incident_livraison';
    case PayoutPaid = 'reversement_effectue';
    case ActivityReport = 'rapport_activite';
    case Shipped = 'colis_expedie';
    case ShippedRecipient = 'colis_expedie_client';
    case ReturnSlip = 'bon_de_retour';
    case ReturnHanded = 'retour_remis';
    case ManagerReport = 'point_semaine_gerant';
    case OrderConfirmedForDate = 'course_validee_date';
    case InvoiceIssued = 'facture_emise';
    case InvoiceReminder = 'facture_rappel';
    case InvoiceOverdue = 'facture_en_retard';
    case ForfaitUsage = 'forfait_consomme';
    case ParcelOnTheWay = 'envoi_en_route';
    case OrderHandedOver = 'course_remise';
    case RateCourse = 'course_a_noter';
    case CourseDelayed = 'course_retardee';
    case StatsAlert = 'alerte_statistique';
    case PaymentMethodChanged = 'moyen_paiement_modifie';
    case CashReceipt = 'versement_recu';
    case CashReminder = 'argent_a_remettre';
    case CashClosing = 'cloture_caisse';
    case RescheduleRequest = 'colis_a_reporter';
    case RescheduleReminder = 'rappel_colis_a_reporter';
    case RescheduleDone = 'colis_reportes';

    public const LANGUAGE = 'fr';

    public function body(): string
    {
        return match ($this) {
            self::OrderConfirmed => 'Bonjour {{1}}, votre course {{2}} pour {{3}} est validée. Frais de livraison : {{4}}. Notre livreur passe bientôt récupérer le colis.',
            self::OrderConfirmedForDate => 'Bonjour {{1}}, votre course {{2}} pour {{3}} est validée pour une livraison le {{4}} ({{5}}). Frais de livraison : {{6}}. Notre livreur passe bientôt récupérer le colis.',
            self::OrderPickedUp => 'Bonjour {{1}}, le colis {{2}} pour {{3}} a été récupéré par notre livreur. Il sera livré prochainement.',
            self::OutForDelivery => 'Bonjour {{1}}, votre colis de {{2}} est en route. Montant à payer au livreur : {{3}}. Code de livraison à lui donner : {{4}}. Suivi du colis : {{5}} . Merci de votre confiance.',
            self::OrderDelivered => 'Bonjour {{1}}, le colis {{2}} pour {{3}} a été livré. Montant encaissé : {{4}}. Merci de votre confiance.',
            self::DeliveryIncident => 'Bonjour {{1}}, incident sur le colis {{2}} pour {{3}} : {{4}}. Choisissez la suite depuis votre espace : {{5}} . Merci.',
            self::PayoutPaid => 'Bonjour {{1}}, votre reversement {{2}} de {{3}} a été effectué par {{4}}. Le détail est dans votre espace client. Merci.',
            self::ActivityReport => 'Bonjour {{1}}, voici votre point {{2}} : {{3}} courses, {{4}} livrées ou expédiées, {{5}} non livrées ou reportées, {{6}} retournées. Encaissé : {{7}}. Frais de livraison : {{8}}. Frais d\'expédition et autres frais : {{9}}. Net : {{10}}. Merci de votre confiance.',
            self::Shipped => 'Bonjour {{1}}, le colis {{2}} pour {{3}} a été expédié par {{4}} (ticket {{5}}). Frais d\'expédition : {{6}}, déduits de votre point. Merci.',
            self::ShippedRecipient => 'Bonjour {{1}}, votre colis de {{2}} a été expédié par {{3}} (ticket {{4}}). Récupérez-le à l\'arrivée auprès du transporteur. Merci de votre confiance.',
            self::ReturnSlip => 'Bonjour {{1}}, notre livreur {{2}} vous rapporte {{3}} colis non livré(s) (bon de retour {{4}}). Détail du bon : {{5}} . Merci.',
            self::ReturnHanded => 'Bonjour {{1}}, {{2}} colis vous ont été rendus (bon de retour {{3}}), reçus par {{4}}. Détail du bon : {{5}} . Merci.',
            self::ManagerReport => 'Bonjour {{1}}, voici le point de la semaine {{2}} pour {{3}} : {{4}} courses créées ({{5}}), {{6}} livrées, taux de livraison {{7}}. Chiffre d\'affaires : {{8}} ({{9}}). Clients à relancer : {{10}}. Toutes les statistiques : {{11}} .',
            self::InvoiceIssued => 'Bonjour {{1}}, votre facture {{2}} ({{3}}, {{4}}) est disponible : {{5}}, à payer avant le {{6}}. Le détail est dans votre espace client. Merci.',
            self::InvoiceReminder => 'Bonjour {{1}}, rappel : votre facture {{2}} arrive à échéance le {{3}}. Reste à payer : {{4}}. Merci.',
            self::InvoiceOverdue => 'Bonjour {{1}}, votre facture {{2}} était à payer le {{3}}. Reste à payer : {{4}}. Merci de la régler ou de nous contacter.',
            self::ForfaitUsage => 'Bonjour {{1}}, votre forfait {{2}} de {{3}} est utilisé à {{4}} : {{5}} sur {{6}} inclus. Au-delà : {{7}} chacun, sur la facture du mois. Merci.',
            self::ParcelOnTheWay => 'Bonjour {{1}}, un envoi de {{2}} est en route vers vous. Code de remise à donner au livreur : {{3}}. Suivi : {{4}} . Merci.',
            self::OrderHandedOver => 'Bonjour {{1}}, la course {{2}} pour {{3}} a été remise le {{4}}. Reçue par : {{5}}. Merci de votre confiance.',
            self::RateCourse => 'Bonjour {{1}}, votre course {{2}} a été faite par {{3}}. Donnez votre avis en un clic : {{4}} . Merci, il nous aide à nous améliorer.',
            self::CourseDelayed => 'Bonjour {{1}}, votre course {{2}} pour {{3}} aura du retard à la suite d\'un imprévu sur le terrain. Nous faisons le nécessaire et vous tenons informé. Merci de votre compréhension.',
            self::StatsAlert => 'Bonjour {{1}}, alerte de {{2}} : {{3}}. Voir les statistiques : {{4}}',
            self::PaymentMethodChanged => 'Bonjour {{1}}, un moyen de paiement a été {{2}} sur votre compte : {{3}}. Si ce n\'est pas vous, prévenez votre agence tout de suite. Merci.',
            self::CashReceipt => 'Bonjour {{1}}, {{2}} a bien reçu votre versement {{3}} du {{4}} : {{5}} (attendu {{6}}). {{7}} Colis rendus : {{8}}. Colis gardés : {{9}}. Merci.',
            self::CashReminder => 'Bonjour {{1}}, vous avez {{2}} encaissés depuis le {{3}} à remettre à la caisse de {{4}}. Passez faire votre versement dès que possible. Merci.',
            self::CashClosing => 'Bonjour {{1}}, la caisse de {{2}} du {{3}} a été clôturée par {{4}}. Entré : {{5}}. Sorti : {{6}}. Espèces comptées : {{7}} (attendu {{8}}). {{9}} Encore chez les livreurs : {{10}}.',
            self::RescheduleRequest => 'Bonjour {{1}}, {{2}} colis prévu(s) {{3}} n\'ont pas pu être ramassés : {{4}}. Choisissez une nouvelle date ici : {{5}} , ou répondez à ce message, par exemple « tout demain » ou « 1 3 lundi ». Merci.',
            self::RescheduleReminder => 'Bonjour {{1}}, rappel : {{2}} colis attendent toujours une nouvelle date de livraison. Choisissez-la ici : {{3}} , ou répondez « tout aujourd\'hui », ou les numéros et le jour. Merci.',
            self::RescheduleDone => 'Bonjour {{1}}, nouvelle date de livraison pour {{2}} colis : {{3}}. Merci de votre confiance.',
        };
    }

    /**
     * Titre de la notification push quand le message part sur le téléphone du client.
     */
    public function notificationTitle(): string
    {
        return match ($this) {
            self::OrderConfirmed => '📋 Course validée',
            self::OrderConfirmedForDate => '📅 Course validée pour une date',
            self::OrderPickedUp => '📦 Colis récupéré',
            self::OutForDelivery => '🛵 Colis en route',
            self::OrderDelivered => '✅ Colis livré',
            self::DeliveryIncident => '⚠️ Incident de livraison',
            self::PayoutPaid => '💰 Reversement effectué',
            self::ActivityReport => '📊 Votre point d\'activité',
            self::Shipped, self::ShippedRecipient => '🚌 Colis expédié',
            self::ReturnSlip => '↩️ Colis en retour',
            self::ReturnHanded => '↩️ Colis rendus',
            self::ManagerReport => '📊 Point de la semaine',
            self::InvoiceIssued => '📄 Nouvelle facture',
            self::InvoiceReminder => '⏰ Facture bientôt à échéance',
            self::InvoiceOverdue => '⚠️ Facture en retard',
            self::ForfaitUsage => '📦 Votre forfait du mois',
            self::ParcelOnTheWay => '🛵 Envoi en route',
            self::OrderHandedOver => '✅ Course remise',
            self::RateCourse => '⭐ Notez votre livreur',
            self::CourseDelayed => '⏳ Course retardée',
            self::StatsAlert => '📉 Alerte statistique',
            self::PaymentMethodChanged => '🔒 Moyen de paiement modifié',
            self::CashReceipt => '🧾 Versement reçu',
            self::CashReminder => '💵 Argent à remettre',
            self::CashClosing => '🔒 Caisse clôturée',
            self::RescheduleRequest => '📅 Colis à reporter',
            self::RescheduleReminder => '📅 Colis à reporter (rappel)',
            self::RescheduleDone => '📅 Nouvelle date de livraison',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OrderConfirmed => 'Au marchand, quand sa course est validée',
            self::OrderConfirmedForDate => 'Au marchand, quand sa course est validée pour un autre jour (date choisie, heure limite passée ou journée fermée)',
            self::OrderPickedUp => 'Au marchand, quand le colis est récupéré',
            self::OutForDelivery => 'Au destinataire, quand le livreur part livrer (avec le code de livraison)',
            self::OrderDelivered => 'Au marchand, quand le colis est livré',
            self::DeliveryIncident => 'Au marchand, en cas d\'échec de livraison, de ramassage ou de report',
            self::PayoutPaid => 'Au marchand, quand son reversement est payé',
            self::ActivityReport => 'Au marchand, point quotidien ou hebdomadaire',
            self::Shipped => 'Au marchand, quand un colis est déposé à la gare (zone d\'expédition)',
            self::ShippedRecipient => 'Au destinataire, quand son colis est déposé à la gare',
            self::ReturnSlip => 'Au marchand, quand un bon de retour de ses colis est confié à un livreur',
            self::ReturnHanded => 'Au marchand, quand ses colis lui ont été rendus (bon de retour signé)',
            self::ManagerReport => 'Aux administrateurs de l\'entreprise, point de la semaine (lundi matin)',
            self::InvoiceIssued => 'Au client sous formule, quand sa facture du mois est émise',
            self::InvoiceReminder => 'Au client, trois jours avant l\'échéance d\'une facture non payée',
            self::InvoiceOverdue => 'Au client, quand une facture n\'est pas payée à l\'échéance (puis chaque semaine)',
            self::ForfaitUsage => 'Au client sous contrat, quand son forfait du mois est utilisé à 80 % puis à 100 %',
            self::ParcelOnTheWay => 'Au destinataire d\'une course de distribution ou de MAD, quand le livreur part (sans montant ; selon les réglages)',
            self::OrderHandedOver => 'Au client, quand sa course de distribution ou de MAD est remise (avec le nom de la personne qui a reçu)',
            self::RateCourse => 'Au client, après la livraison, pour noter le livreur (si l\'entreprise le veut : Réglages › Notation)',
            self::CourseDelayed => 'Au client, quand un imprévu sur le terrain (panne, accident…) retarde sa course (Réglages › Événements terrain)',
            self::StatsAlert => 'Aux administrateurs, quand un indicateur passe un seuil (Statistiques › Analyse et partage › Partage et alertes)',
            self::PaymentMethodChanged => 'Au marchand, quand un moyen de paiement est ajouté, modifié ou retiré sur son compte (sécurité)',
            self::CashReceipt => 'Au livreur, quand la caisse reçoit son versement (reçu : montant, écart, colis rendus et gardés)',
            self::CashReminder => 'Au livreur, quand il garde l\'argent encaissé trop longtemps ou au-delà du plafond de l\'entreprise',
            self::CashClosing => 'Aux administrateurs de l\'entreprise, résumé de la clôture de la caisse du jour',
            self::RescheduleRequest => 'Au marchand, quand des colis n\'ont pas pu être ramassés à leur date : choisir une nouvelle date (message du soir ou demande du dispatch)',
            self::RescheduleReminder => 'Au marchand, rappel le matin quand il n\'a pas encore choisi la nouvelle date de ses colis',
            self::RescheduleDone => 'Au marchand, quand l\'agence donne elle-même une nouvelle date à ses colis pas ramassés',
        };
    }

    /**
     * Exemples demandés par Meta lors de la soumission.
     *
     * @return list<string>
     */
    public function example(): array
    {
        return match ($this) {
            self::OrderConfirmed => ['Boutique Chic', 'E-000427', 'Awa Koné (Yopougon)', '1 500 F'],
            self::OrderConfirmedForDate => ['Boutique Chic', 'E-000427', 'Awa Koné (Yopougon)', 'mardi 21/10', 'livraisons du jour closes depuis 16:00', '1 500 F'],
            self::OrderPickedUp => ['Boutique Chic', 'E-000427', 'Awa Koné (Yopougon)'],
            self::OutForDelivery => ['Awa', 'Boutique Chic', '13 500 F', '4821', 'https://exemple.ci/suivi/7K2M9PQX4TRD'],
            self::OrderDelivered => ['Boutique Chic', 'E-000427', 'Awa Koné (Yopougon)', '13 500 F'],
            self::DeliveryIncident => ['Boutique Chic', 'E-000427', 'Awa Koné (Yopougon)', 'Client injoignable', 'https://exemple.ci/marchand/courses/12'],
            self::PayoutPaid => ['Boutique Chic', 'RV-2610-0004', '154 000 F', 'Wave'],
            self::ActivityReport => ['Boutique Chic', 'du 08/10/2026', '24', '20', '3', '1', '310 000 F', '36 000 F', '6 000 F', '268 000 F'],
            self::Shipped => ['Boutique Chic', 'E-000427', 'Awa Koné (Bouaké)', 'UTB Adjamé', 'A-15234', '3 000 F'],
            self::ShippedRecipient => ['Awa', 'Boutique Chic', 'UTB Adjamé', 'A-15234'],
            self::ReturnSlip => ['Boutique Chic', 'Koffi', '4', 'BR-261009-00012', 'https://exemple.ci/bon-de-retour/12'],
            self::ReturnHanded => ['Boutique Chic', '4', 'BR-261009-00012', 'Mariam Koné', 'https://exemple.ci/bon-de-retour/12'],
            self::PaymentMethodChanged => ['Boutique Chic', 'ajouté', 'Wave 07 09 98 08 85'],
            self::CashReceipt => ['Koffi', 'Rapide Express', 'VR-261030-0042', '30/10 à 17:40', '118 000 F', '120 000 F', 'Écart de 2 000 F retenu sur votre paie.', '2', '1'],
            self::CashReminder => ['Koffi', '342 000 F', '28/10 à 16:00', 'Rapide Express'],
            self::CashClosing => ['Awa', 'Rapide Express', '30/10', 'Mariam', '612 000 F', '438 500 F', '153 500 F', '155 500 F', 'Écart : −2 000 F (monnaie rendue à un livreur).', '128 000 F'],
            self::RescheduleRequest => ['Boutique Chic', '3', 'aujourd\'hui', '1) E-000427 Awa K. (Yopougon) ; 2) E-000431 Yao B. (Cocody) ; 3) E-000436 Koné A. (Plateau)', 'https://rapide.jibiat.com/reporter/K7PQ2xZ8'],
            self::RescheduleReminder => ['Boutique Chic', '2', 'https://rapide.jibiat.com/reporter/K7PQ2xZ8'],
            self::RescheduleDone => ['Boutique Chic', '2', 'E-000427 le ven. 6 nov. ; E-000431 le lun. 9 nov.'],
            self::ManagerReport => ['Awa', 'du 05/10 au 11/10', 'Rapide Express', '312', '+12 %', '287', '94 %', '430 500 F', '+8 %', '3', 'https://exemple.ci/admin/statistiques'],
            self::InvoiceIssued => ['Boutique Chic', 'DIS-202610-0001', 'Distribution', 'octobre 2026', '53 800 F', '15/11/2026'],
            self::InvoiceReminder => ['Boutique Chic', 'DIS-202610-0001', '15/11/2026', '53 800 F'],
            self::InvoiceOverdue => ['Boutique Chic', 'DIS-202610-0001', '15/11/2026', '53 800 F'],
            self::ForfaitUsage => ['Boutique Chic', 'Distribution sous contrat', 'octobre 2026', '80 %', '80', '100', '800 F'],
            self::ParcelOnTheWay => ['Jean', 'Ivoire Assurances', '4821', 'https://exemple.ci/suivi/7K2M9PQX4TRD'],
            self::OrderHandedOver => ['Ivoire Assurances', 'E-000427', 'Jean Kouadio (Plateau)', '24/10 à 10:42', 'Mme Bamba, secrétariat'],
            self::RateCourse => ['Boutique Chic', 'E-000427', 'Koffi', 'https://exemple.ci/marchand/courses/12'],
            self::CourseDelayed => ['Boutique Chic', 'E-000427', 'Awa Koné (Yopougon)'],
            self::StatsAlert => ['Awa', 'Livraison Express', 'taux de réussite de Yopougon à 72 % (seuil 80 %)', 'https://app.exemple.com/admin/statistiques'],
        };
    }

    public function parameterCount(): int
    {
        return count($this->example());
    }

    /**
     * Texte final, paramètres remplacés.
     *
     * @param  list<string>  $params
     */
    public function render(array $params): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $params[(int) $m[1] - 1] ?? '', $this->body());
    }
}
