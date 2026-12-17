# Magasin : pièces et moyens généraux

Le magasin tient le stock de ce que l'entreprise achète pour travailler : pièces et consommables de l'atelier
(plaquettes, pneus, huile), équipements remis aux livreurs (casques, sacs de livraison, tenues), téléphones,
outillage. Écran **Équipe › Véhicules et atelier › Magasin** (`/admin/magasin`).

Il est séparé du **Stock** des clients (marchandises des marchands, lié aux courses) : rien n'est partagé.

## Droit
« Magasin (pièces et moyens généraux) » (`supplies.manage`) : l'administrateur et le responsable du parc l'ont ; on
peut le donner à un rôle sur mesure (magasinier).

## Articles
Nom, catégorie (pièce détachée, consommable, équipement du livreur, téléphone et appareil, outillage, autre), unité
(pièce, paire, litre…), référence, seuil d'alerte, précisions (modèles compatibles). Un article qui ne sert plus
s'archive : il garde son historique et sort des totaux.

## Mouvements
| Mouvement | Effet | Demandé |
|---|---|---|
| **Entrée** | ajoute au magasin | quantité ; prix d'achat, fournisseur, facture (photo ou PDF) si on les a |
| **Sortie** | retire du magasin | quantité et motif (véhicule, usage) ; pour une personne, préférer **Remettre** |
| **Perte ou casse** | retire du magasin | quantité et ce qui s'est passé |
| **Inventaire** | la quantité comptée remplace la quantité en magasin | quantité comptée (aucun écart : rien n'est écrit) |

- Une sortie ne dépasse jamais ce qui reste en magasin.
- Le journal ne se modifie pas : une erreur se corrige par un inventaire.
- **Prix moyen** : chaque entrée chiffrée recalcule le prix de l'article (moyenne pondérée des achats). Les sorties
  et la valeur du stock sont comptées à ce prix.

## Dotations
Onglet **Dotations** : ce que détient chaque personne (mécanicien, livreur, membre de l'équipe), avec sa valeur.

- **Remettre** : l'article passe du magasin à la dotation de la personne (pièces dans la caisse d'un mécanicien,
  casque, sac de livraison ou téléphone d'un livreur). On ne remet rien à un compte suspendu ni à un compte client.
- **Retour au magasin** : fin de contrat, changement de matériel.
- **Perte ou casse** et **Inventaire** se font aussi dans la dotation d'une personne (ce qu'elle a vraiment).
- Un compte suspendu qui détient encore du matériel reste affiché, marqué « à récupérer ».
- Le journal garde les deux côtés d'une remise : la sortie du magasin et l'entrée chez la personne.

### Mécanicien
- Onglet **Pièces** de son application (`/mecanicien/pieces`) : sa dotation.
- **Clôture d'une panne** : il choisit les pièces utilisées dans sa dotation. Elles en sortent (mouvement « Utilisé
  sur une panne », relié à l'intervention), sont comptées au prix moyen du magasin et entrent dans le coût porté au
  carnet du véhicule. Une pièce hors dotation se saisit toujours à la main, avec son prix.

## Alertes
Le magasin passe sous le seuil d'un article, puis tombe à zéro : les comptes qui ont le droit « Magasin » sont
prévenus (cloche, temps réel), une fois par franchissement. Le lien ouvre la liste des articles à réapprovisionner.

## Technique
- Tables `supply_items`, `supply_locations` (le magasin, ou la dotation d'une personne : `kind`, `user_id`),
  `supply_levels` (cache, recalculable par `SupplyRoom::rebuild`), `supply_movements` (journal immuable).
- `App\Services\Supplies\SupplyRoom` : tous les mouvements passent par lui (niveau verrouillé, journal, alerte).
- API `/api/v1/supplies` (liste, création, modification), `/supplies/{article}/movements`, `/supplies/movements`,
  `/supplies/holders`, `/supplies/{article}/handover`, `/supplies/{article}/return` ; mécanicien : `/mechanic/supplies`.

## Lots suivants
Achats sur place reliés au magasin ; statistiques (coût des pièces par véhicule et par mécanicien) ; dotation visible
par le livreur dans son application.
