# logistica/socle (paquet local)

Copie, propriété de Logistica, de `habibou84/socle` à la version `18421fc` (20 novembre 2026), reprise le
21 décembre 2026 pour que Logistica ne dépende d'aucun dépôt extérieur. Le texte ci-dessous est celui d'origine ;
les évolutions se font désormais ici, dans le dépôt de Logistica.

## Origine

Briques techniques communes à **Jibiat** (`habibou84/deliverynew`) et **Jibiat Marchand** (`habibou84/ecommerce`),
sans logique métier (voir `docs/PLAN.md` §4.5) :

| Classe | Rôle |
|---|---|
| `Money` | Affichage des montants (`12 500 F`) |
| `PhoneNumber` | Normalisation E.164, affichage, mobiles ivoiriens |
| `Rules\PhoneNumber` | Règle de validation Laravel |
| `Sms\SmsGateway`, `Sms\LogSmsGateway`, `Sms\TwilioSmsGateway` | Envoi de SMS (pilote `log` en développement) |
| `Webhooks\WebhookSignature` | Signature et vérification HMAC des webhooks (`X-Webhook-Signature`) |
| `Places\Places` | Liste commune des lieux (villes, communes, quartiers), codes fixes, recherche dans un texte |
| `Contract\Contract` | Contrat de l'API publique de Jibiat et de ses webhooks (schémas, exemples, statuts, événements) |

Installation (dépôt public, versions étiquetées `vX.Y.Z`) :

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/habibou84/socle" }],
"require": { "habibou84/socle": "^1.0@dev" }
```

La branche `main` porte la version 1.7.x (alias Composer `1.7.x-dev`) ; le `composer.lock` de chaque application
fixe le commit exact. Toute modification passe par ce dépôt, puis `composer update habibou84/socle` dans chaque
application. Quand des étiquettes `vX.Y.Z` seront publiées, les applications pourront exiger `^1.0`. La signature des webhooks fait partie du contrat entre les deux applications : ne la changez qu'avec
une nouvelle version majeure.

Configuration (`config/services.php` de l'application) :

```php
'sms' => [
    'driver' => env('SMS_DRIVER', 'log'), // log | twilio | none
    'sender' => env('SMS_SENDER', 'Jibiat'),
    'twilio' => ['sid' => env('TWILIO_SID'), 'token' => env('TWILIO_TOKEN'), 'from' => env('TWILIO_FROM')],
],
```

## Contrat entre Jibiat et Jibiat Marchand

`contract/v1/` décrit ce que Jibiat Marchand lit de l'API publique de Jibiat (`/api/public/v1`) et de ses webhooks :

- `schemas/` : un schéma JSON par réponse ou webhook (`order`, `order-response`, `order-list`, `webhook`,
  `order-webhook`, `payout-webhook`, `payout`, `payout-list`, `me`, `zones`, `delivery-day`, `quote`,
  `webhook-created`, `error`, `directory`, `directory-quotes`, `connect-token`, `connect-direct-request`, `connect-direct`,
  `connect-decision`, `merchant-app`, `premium-card-request`, `premium-card`, `premium-card-list`). La course porte `ratings` depuis la 1.3, `label_url` depuis la 1.5, `cancellation` depuis la 1.9, `reschedule` depuis la 1.10, `return_cause` depuis la 1.11. Seuls les champs réellement lus sont obligatoires ; les champs en plus sont permis.
- `examples/` : des réponses et webhooks réels, chacun avec son schéma (`"$schema": "order-response"`). Les dates
  relatives s'écrivent `{{today}}`, `{{today+1}}`, `{{now}}`.

```php
use Jibiat\Socle\Contract\Contract;

Contract::validate('order-response', $response->json()); // [] si conforme, sinon la liste des écarts
Contract::example('order-failed-needs-decision');      // réponse simulée, dates du jour
Contract::ORDER_STATUSES; Contract::WEBHOOK_EVENTS;
```

Les deux côtés le testent :

- **Jibiat** (fournisseur) appelle ses vraies routes et capture ses vrais webhooks, puis les valide contre les
  schémas ; ses énumérations `OrderStatus` et `WebhookEvent` doivent égaler `Contract::ORDER_STATUSES` et
  `Contract::WEBHOOK_EVENTS`.
- **Jibiat Marchand** (client) simule Jibiat avec les exemples et vérifie qu'il les comprend tous (chaque statut
  a son équivalent, dates, décision attendue, retour, encaissement, photos).

### Lieux communs (1.7)

Les deux applications utilisent la même liste de lieux, `Jibiat\Socle\Places\Places` :

```php
use Jibiat\Socle\Places\Places;

Places::all();                     // [['code' => 'abidjan-cocody-angre', 'type' => 'neighborhood', 'name' => 'Angré', 'parent' => 'abidjan-cocody', 'aliases' => []], …]
Places::label('abidjan-cocody-angre');   // « Angré, Cocody »
Places::lineage('abidjan-cocody-angre'); // ['abidjan-cocody-angre', 'abidjan-cocody', 'abidjan']
Places::inText('yop siporex');      // le quartier Siporex de Yopougon (le plus précis d'abord)
Places::named('riv 3');             // Riviera 3, par son nom ou une variante exacte
```

Un code ne change jamais. Depuis la 1.13, la liste est le référentiel unique des deux applications : quartiers des
13 communes d'Abidjan et des grandes villes. Ni les e-commerçants ni les entreprises n'ajoutent de lieux : un quartier
manquant est signalé, puis ajouté ici pour tout le monde. `Places::checksum()` change quand la liste change ; chaque
application resynchronise alors ses lieux au déploiement. Chez Jibiat, chaque zone d'une entreprise porte le code de son lieu (`place` dans
`GET /zones`, `null` pour une zone propre à l'entreprise). Pour créer une course (`POST /orders`) ou demander un
devis (`POST /quotes`), Jibiat Marchand peut envoyer `delivery_place` et `pickup_place` (codes) à la place de
`delivery_zone_id` et `pickup_zone_id` : Jibiat prend la zone de ce lieu, sinon celle du lieu qui le contient
(quartier, puis commune). Un identifiant de zone envoyé passe avant le code.

### Annuaire et connexion en un clic (1.2)

**Annuaire** : `GET https://jibiat.com/api/public/directory` (sans clé), schéma `directory`. Seules les entreprises
qui l'ont choisi y figurent. `stats` porte sur les 90 derniers jours ; `success_rate` (0 à 1) et
`average_delivery_hours` valent `null` sous 20 courses. `accepts` : `signup` (le marchand ouvre son compte seul) ou
`request` (sa demande est validée par l'entreprise).

**Connexion en un clic** (autorisation de type OAuth 2 avec PKCE, sans secret) :

1. Jibiat Marchand ouvre `connect_url` avec `client_id=jibiat-marchand`, `redirect_uri` (adresse de retour, hôte
   déclaré chez Jibiat), `state`, `code_challenge` (SHA-256 en base64url du `code_verifier`),
   `code_challenge_method=S256`, et pour préremplir : `business_name`, `phone`, `city`.
2. Le marchand se connecte, ouvre son compte ou demande à devenir client, puis autorise l'accès.
3. Retour sur `redirect_uri` avec `code` et `state` (valable 10 minutes, une seule fois) ; sinon `error` :
   `access_denied` (refusé) ou `request_pending` (demande envoyée, l'entreprise doit la valider ; le marchand
   recommence ensuite).
4. `POST {url}/api/public/connect/token` avec `grant_type=authorization_code`, `client_id`, `code`,
   `code_verifier`, `redirect_uri` : réponse `connect-token` (clé `lv_…` avec ses portées, dont `webhooks:write`).
   Erreur : `400` avec `error` = `invalid_grant` ou `invalid_request`.

### Notation du livreur (1.3)

La course porte `ratings` (absent avec une version plus ancienne de Jibiat : rien à afficher) :

- `can_rate` : l'e-commerçant peut noter le livreur (course livrée, pas encore notée, 7 jours au plus).
- `merchant` : sa note (`score` de 1 à 5, `tags` parmi `Contract::MERCHANT_RATING_TAGS`, `comment`, `rated_at`), ou `null`.
- `recipient` : la note laissée par son client (`score`, `comment`, `rated_at`), ou `null`. Anonyme : ni nom ni numéro.

Noter : `POST /api/public/v1/orders/{tracking_code}/rating` (portée `orders:write`) avec `score` (1 à 5), `tags`
(facultatif) et `comment` (facultatif, 500 caractères) ; réponse `order-response`. `422` si la course n'est pas
livrée, déjà notée ou livrée depuis plus de 7 jours.

### Annulation : qui et pourquoi (1.9)

La course porte `cancellation` (`null` tant qu'elle n'est pas annulée ; absent avec une version plus ancienne de Jibiat) :

- `by` : `merchant` (l'e-commerçant) ou `company` (l'entreprise de livraison) ; `name` : la personne, `role` : son rôle
  dans l'entreprise (`null` côté e-commerçant).
- `reason` : code du motif, parmi `Contract::CANCEL_REASONS_MERCHANT` ou `Contract::CANCEL_REASONS_COMPANY` selon
  `by` (`null` pour une annulation ancienne sans motif) ; `reason_label` ; `note` : la précision écrite.
- `rejected` : `true` quand l'entreprise a refusé la course à la création (statut `rejected`) ; `cancelled_at`.

Annuler : `POST /api/public/v1/orders/{tracking_code}/cancel` (portée `orders:write`) avec `reason_code` parmi
`Contract::CANCEL_REASONS_MERCHANT` et `reason` (précision, obligatoire avec `other`). Un motif est obligatoire :
`reason_code`, ou à défaut `reason` seul (compté comme `other`). Exemple : `order-cancelled`.

### Colis pas ramassé à sa date : nouvelle date (1.10)

Quand un colis n'a pas été ramassé à son jour de livraison, l'entreprise demande à l'e-commerçant une nouvelle date
(message du soir ou demande du dispatch). Tant que la réponse est attendue, la course porte `reschedule` (`null`
sinon ; absent avec une version plus ancienne de Jibiat) et elle n'apparaît plus chez les livreurs :

- `status` : `pending` ; `missed_day` : le jour de livraison passé ; `requested_at` ; `max_date` : date la plus
  lointaine acceptée (aujourd'hui + `Contract::RESCHEDULE_MAX_DAYS` jours) ; `answer_url` : page de réponse sans
  connexion (lien personnel), ou `null`.

Répondre : `POST /api/public/v1/orders/{tracking_code}/reschedule` (portée `orders:write`) avec `date`
(`YYYY-MM-DD`, d'aujourd'hui à `max_date`) ; réponse `order-response`, `reschedule` repasse à `null` et la course
revient chez les livreurs à cette date. Annuler : `POST …/cancel` comme d'habitude. Le même report reste possible
sans demande en cours (colis pas encore ramassé). Un événement `order.updated` part à chaque changement.
Exemple : `order-reschedule-requested`.

### Pourquoi le colis repart : `return_cause` (1.11)

Quand `return_requested` vaut `true`, la course porte `return_cause` (`null` sans retour ; absent avec une version
plus ancienne de Jibiat) : `refused` (le client a refusé le colis), `max_attempts` (tentatives épuisées), `company`
(décision de l'entreprise) ou `merchant` (l'e-commerçant l'a demandé). Le retour n'est donc « demandé » par
l'e-commerçant que pour `merchant` : afficher la phrase de `Contract::RETURN_CAUSES`, pas « Retour demandé ».
Une valeur inconnue doit s'afficher comme un retour sans raison précise. Exemples : `order-refused`,
`order-return-requested`.

### Parrainage des marchands par les entreprises (1.4)

Une entreprise invite ses marchands sur Jibiat Marchand (lien `…/creer-ma-boutique?partenaire={slug}`) ; elle reçoit
une part de l'abonnement de chaque marchand parrainé (taux et durée dans `commission`), payée par Jibiat Marchand.

Jibiat Marchand tient l'entreprise informée avec la clé de la connexion du marchand à cette entreprise :
`PUT /api/public/v1/merchant-app` (toute portée), corps = l'objet `data` du schéma `merchant-app` sans `reported_at` ;
réponse `merchant-app` (ce que Jibiat a enregistré, avec `reported_at`). Envoyé seulement pour une boutique parrainée
par l'entreprise de la clé (`referred` vaut alors `true`), à chaque paiement d'abonnement et une fois par jour.

- `plan.status` : parmi `Contract::MERCHANT_APP_PLAN_STATUSES` (`none` : pas d'abonnement).
- `commission` : `rate` (0 à 1), `months` (durée à compter du premier paiement), `ends_at` (`null` avant le premier
  paiement), montants entiers en `currency` : `earned_total` (gagné depuis le début), `earned_month` (mois en cours),
  `paid_total` (déjà versé à l'entreprise).

### Étiquette de la course (1.5)

La course porte `label_url` (absent avec une version plus ancienne de Jibiat : pas de bouton) : l'étiquette
10 × 15 cm à imprimer (QR code de suivi, expéditeur, destinataire, montant à encaisser selon les réglages de
l'entreprise), ouverte sans connexion. Le lien est signé et valable 7 jours : prenez celui de la dernière lecture de
la course ou du dernier webhook, ne le gardez pas plus longtemps. L'impression est notée chez l'entreprise.

### Cartes Membre Premium Jibiat Marchand (1.6)

Une entreprise de Jibiat offre à ses meilleurs marchands la carte « Membre Premium Jibiat Marchand » : à la main,
ou toute seule quand le marchand remplit les conditions de l'entreprise (carte automatique). C'est **Jibiat** qui
appelle **Jibiat Marchand**, de serveur à serveur, avec un secret partagé (variable d'environnement des deux côtés,
jamais dans le code) :

- `X-Jibiat-Timestamp` (secondes) et `X-Jibiat-Signature` = `WebhookSignature::sign(secret, timestamp, contenu)`,
  refusé au-delà de 5 minutes. Le contenu signé est le corps brut pour `POST`, le chemin avec sa requête pour `GET`
  et `DELETE` (ex. `/api/partners/v1/premium-cards?company=livraison-express-ci`). `401` si la signature est fausse.
- `POST {Jibiat Marchand}/api/partners/v1/premium-cards`, corps `premium-card-request` : `201` et `premium-card`
  (carte créée), ou `200` et la carte déjà offerte à ce marchand (`company.slug` + `merchant.reference`) si elle
  n'est pas annulée. `merchant.reference` est l'identifiant du marchand chez Jibiat.
- `GET …/premium-cards?company={slug}` : `premium-card-list`, les cartes de l'entreprise, les plus récentes d'abord.
- `DELETE …/premium-cards/{code}?company={slug}` : annule une carte de l'entreprise ; réponse `premium-card`.

La carte : `url` (page du QR code, où le marchand ouvre ou rattache sa boutique ; la boutique créée est parrainée par
l'entreprise, voir 1.4), `label` à afficher tel quel, offre `plan` pendant `free_months` mois à partir de
l'activation (`free_until`), puis `discount_rate` (0 à 1) de réduction sur l'abonnement tant que le marchand livre
avec l'entreprise. `state` parmi `Contract::PREMIUM_CARD_STATES`. Qui paie les cartes et combien chaque entreprise
peut en offrir se règle chez Jibiat ; l'offre (offre, mois, réduction) se règle chez Jibiat Marchand.

Depuis 1.8, la demande peut porter `offer` (`plan` parmi `Contract::PREMIUM_CARD_PLANS`, `free_months` de 0 à 36,
`discount_rate` de 0 à 0,9) : la formule choisie par l'entreprise, dans les limites fixées par la console Jibiat.
Jibiat Marchand l'applique à la carte ; sans `offer`, il applique sa formule par défaut. La carte rendue décrit
toujours la formule réellement appliquée.

### Connexion directe et devis de l'annuaire (1.12)

Jibiat Marchand ouvre le compte d'une boutique chez une entreprise **sans redirection, sans mot de passe et sans
code** : les deux serveurs se parlent directement. Le marchand touche « Travailler avec … » (écran des entreprises
ou choix du livreur d'une commande) et confirme qu'il partage les informations de sa boutique. La connexion en un
clic de la 1.2 reste valable (applications tierces, entreprises qui n'ont pas `direct`).

**Signature** : comme pour les cartes Premium (1.6), `X-Jibiat-Timestamp` et `X-Jibiat-Signature` =
`WebhookSignature::sign(secret, timestamp, contenu)`, refusé au-delà de 5 minutes, dans les deux sens. Le secret
est celui du client `jibiat-marchand` (variable d'environnement des deux côtés, jamais dans le code). Contenu signé :
le corps brut pour `POST`, le chemin avec sa requête pour `GET` et `DELETE`. `401` si la signature est fausse.

**Devis de l'annuaire** : `POST https://jibiat.com/api/public/directory/quotes` (sans clé ni signature) avec
`delivery_place` (code du lieu, obligatoire), `pickup_place`, `weight_kg`, `fragile` et `slugs` (facultatifs) ;
réponse `directory-quotes`, une ligne par entreprise de l'annuaire qui a `direct`. `total` est le prix de la grille
par défaut de l'entreprise, celle que reçoit un nouveau marchand : c'est le prix qui sera appliqué après la
connexion. `covered` à `false` : l'entreprise ne livre pas ce lieu (`total` à `null`, `message` dit pourquoi).

**Connexion directe** : `POST {url}/api/public/connect/direct`, corps `connect-direct-request`, réponse
`connect-direct` (`201` à la création, `200` si `request_id` est déjà connu : même demande, même réponse).

- `owner.phone_verified_at` est obligatoire : seul un téléphone vérifié par Jibiat Marchand est accepté.
- `consent_at` : moment où le marchand a accepté de partager les informations de sa boutique.
- `waiting_orders` : colis qui attendent déjà l'ouverture du compte (affiché à l'entreprise) ; avec au moins un colis,
  `decide_before` = maintenant + `Contract::CONNECT_DIRECT_WAIT_HOURS` heures.
- `activity` (facultatif, avec l'accord du marchand) : aperçu de son activité pour aider l'entreprise à décider.

`status` parmi `Contract::CONNECT_DIRECT_STATUSES` :

- `connected` : nouveau marchand et inscriptions ouvertes ; compte créé, `connection` porte la clé (`api_key`,
  `scopes`, `merchant`). La clé ne passe que de serveur à serveur.
- `pending` : inscriptions sur demande ; l'entreprise est prévenue et décide. `connection` à `null`.
- `confirmation` : le téléphone a déjà un compte chez l'entreprise. Il n'est **jamais** rattaché sans l'accord du
  marchand : Jibiat lui demande sur WhatsApp « Oui / Non ».
- `declined`, `cancelled`, `expired` : fin de la demande, `reason` dit pourquoi quand l'entreprise l'a écrit.

Suivre ou annuler : `GET {url}/api/public/connect/direct/{request_id}` et `DELETE …/{request_id}` (signés), réponse
`connect-direct`. Une demande annulée ou expirée ne peut plus être acceptée.

**Décision** : dès que la demande `pending` ou `confirmation` est tranchée ou expire, Jibiat appelle
`POST {Jibiat Marchand}/api/partners/v1/connections` (signé), corps `connect-decision` (`status` parmi
`Contract::CONNECT_DECISION_STATUSES`, `connection` avec la clé quand `connected`). Jibiat Marchand répond `200` ; sans
réponse, Jibiat réessaie, et Jibiat Marchand peut toujours relire l'état par `GET`. Une décision déjà reçue pour le
même `request_id` est ignorée.

Exemples : `directory-quotes`, `connect-direct-request`, `connect-direct-connected`, `connect-direct-pending`,
`connect-direct-confirmation`, `connect-decision-connected`, `connect-decision-declined`. L'annuaire porte `direct`.

**Règle de version** (`Contract::VERSION`) :

- *Ajouter* un champ, un statut, un événement ou un exemple : version 1.x suivante. Jibiat Marchand doit d'abord
  savoir le recevoir (un statut inconnu ne doit rien casser), puis Jibiat l'envoie.
- *Retirer, renommer ou changer le type* d'un champ, retirer un statut ou un événement : nouvelle version majeure
  (`contract/v2`), annoncée et déployée des deux côtés ; Jibiat garde `v1` tant que Jibiat Marchand l'utilise.
- Après chaque changement : `composer update habibou84/socle` dans les deux applications, leurs tests du contrat
  doivent passer avant la mise en production.
