# API de direction

API lue par **Logistica Direction** (`Logistica-Delivery/logistica-direction`), l'application des dirigeants. Elle renvoie les
calculs des statistiques de Logistica, tels quels, pour toute l'entreprise. **Lecture seule, sauf les objectifs.**

Adresse : `https://app.logisticadelivery.com/api/direction/v1/…`

## Clé

Les clés se gèrent sur le serveur, jamais dans l'application :

```bash
# Dans /opt/logistica (production) ou /opt/logistica-preprod (préproduction)
docker compose exec -u www-data app php artisan direction:key create "Logistica Direction" --objectives
docker compose exec -u www-data app php artisan direction:key list
docker compose exec -u www-data app php artisan direction:key revoke <préfixe>
```

- `--objectives` : la clé peut aussi fixer les objectifs. Sans cette option, elle ne fait que lire.
- `--expires=AAAA-MM-JJ` : dernier jour de validité (facultatif).
- La clé (`ld_…`) s'affiche **une seule fois** ; Logistica n'en garde que l'empreinte. À ranger dans le `.env` de Logistica Direction.
- Pour la remplacer : en créer une, la mettre en place, puis révoquer l'ancienne.
- Elle est à part des clés des clients (`lv_…`) : aucune des deux n'ouvre l'API de l'autre.

Chaque appel envoie `Authorization: Bearer ld_…`. En préproduction, ajouter l'en-tête `X-Preprod-Access` avec le code d'accès.
Limite : 60 requêtes par minute et par clé (`DIRECTION_API_RATE_LIMIT`).

## Lectures (`GET`)

Toutes répondent `{ "data": … }`. Montants en francs CFA, entiers.

- **période** : `from` et `to` (AAAA-MM-JJ), un an au plus ; par défaut du 1er du mois à aujourd'hui ;
- **activité** : `activity` = `ecommerce`, `distribution` ou `mad` ; par défaut toutes.

| Chemin | Contenu | Paramètres |
|---|---|---|
| `me` | Entreprise, droits de la clé, activités, adresse de l'application | |
| `overview` | Activités côte à côte, douze mois, points à décider, `overdue` (voir plus bas) | période |
| `forecast` | Prévision du chiffre d'affaires sur trois mois | |
| `simulator` | Point de départ du simulateur (dernier mois terminé) | |
| `activities/{ecommerce\|distribution\|mad}` | Indicateurs propres à l'activité | période |
| `teams` | Livreurs, charge par zone, paie, véhicules, agents | période |
| `objectives` | Objectifs d'un mois face au réalisé | `month` (AAAA-MM) |
| `alerts` | Alertes du moment, selon les réglages de Logistica ; rien n'est envoyé | |
| `finances` | Revenus, dépenses, argent en circulation | période, activité |
| `profitability` | Rentabilité par client, zone, livreur, contrat | période, activité |
| `performance` | Tendances sur treize mois | activité |
| `fixed-costs` | Frais fixes et ce que chacun coûte sur la période | période |
| `governance/overview` | Courses créées et livrées, taux, heures de pointe | période, activité |
| `governance/deliveries` | Livraisons : délais, premières tentatives, échecs | période, activité |
| `governance/quality` | Délais tenus, échecs, lots, présence MAD | période, activité |
| `governance/zones` | Zones | période, activité |
| `governance/merchants` | Clients : volumes, soldes, clients à relancer | période, activité |
| `governance/clients` | Fidélité, clients en baisse, concentration, délais de paiement | période, activité |
| `governance/vehicles` | Parc : coûts, consommation, immobilisation | période |
| `governance/field-events` | Événements terrain | période |

`overview.overdue` : factures échues depuis plus de 30 jours, avec le total de chaque activité et la liste des clients (activité,
montant, échéance la plus ancienne, jours de retard). L'e-commerce y vaut 0 tant que ses clients ne reçoivent pas de facture
dans Logistica : ce qu'ils doivent est dans `finances` (`circulation.owed_by_merchants`).

Les liens (`href`) des points à décider et des alertes sont relatifs à `app_url` (voir `me`).

## Fixer les objectifs (`PUT objectives`)

```json
{ "objectives": { "global": { "revenue": 5000000 }, "ecommerce": { "margin_per_delivery": 300 }, "mad": { "revenue": null } } }
```

Seuls les indicateurs envoyés changent ; `null` retire un objectif. La réponse donne tous les objectifs. Ils valent pour chaque
mois, jusqu'au prochain changement, et ce sont ceux de l'écran **Statistiques › Objectifs**. Logistica ne garde pas
d'historique : c'est Logistica Direction qui le tient.

| Portée | Indicateurs |
|---|---|
| `global` | `revenue`, `margin` |
| `ecommerce` | `revenue`, `margin`, `delivered`, `quality` (taux de livraison), `margin_per_delivery` |
| `distribution` | `revenue`, `margin`, `delivered`, `quality` (délai tenu) |
| `mad` | `revenue`, `margin`, `delivered`, `quality` (présence) |
| `teams` | `per_day`, `success_rate`, `minutes`, `pay_per_delivery` |

## Données personnelles

Les noms des clients, des livreurs et des agents sont envoyés là où la décision en a besoin. Téléphones, e-mails, contacts,
adresses et notes libres ne sortent jamais : `DirectionApiController` les retire à tous les niveaux de chaque réponse.

## Erreurs

`401` clé manquante, inconnue, expirée ou révoquée ; `403` écriture sans le droit, ou entreprise suspendue ; `405` écriture
ailleurs que sur les objectifs ; `422` paramètre refusé (`errors`) ; `429` trop de requêtes.
