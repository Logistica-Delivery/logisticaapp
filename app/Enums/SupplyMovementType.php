<?php

namespace App\Enums;

/**
 * Mouvements du magasin (pièces, consommables, équipements).
 */
enum SupplyMovementType: string
{
    // Achat chez un fournisseur, don, récupération
    case Receipt = 'receipt';
    // Sortie du magasin (utilisé, remis, monté sur un véhicule)
    case Issue = 'issue';
    // Correction après inventaire
    case Adjustment = 'adjustment';
    // Perte, casse, vol
    case Loss = 'loss';
    // Remise à une personne (mécanicien, livreur) : sort du magasin, entre dans sa dotation
    case Handover = 'handover';
    // Retour au magasin : sort de la dotation, rentre au magasin
    case Return = 'return';
    // Pièce de la dotation d'un mécanicien utilisée sur une panne
    case Consumption = 'consumption';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Entrée',
            self::Issue => 'Sortie',
            self::Adjustment => 'Inventaire',
            self::Loss => 'Perte ou casse',
            self::Handover => 'Remise',
            self::Return => 'Retour au magasin',
            self::Consumption => 'Utilisé sur une panne',
        };
    }
}
