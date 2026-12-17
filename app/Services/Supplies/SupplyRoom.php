<?php

namespace App\Services\Supplies;

use App\Enums\Permission;
use App\Enums\SupplyMovementType;
use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Repair;
use App\Models\SupplyItem;
use App\Models\SupplyLevel;
use App\Models\SupplyLocation;
use App\Models\SupplyMovement;
use App\Models\User;
use App\Notifications\SupplyAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Magasin (moyens généraux) : tous les mouvements passent par ici. Chaque mouvement met à jour le niveau
 * (verrouillé) et s'inscrit au journal immuable supply_movements. Le prix d'un article est son prix d'achat moyen
 * pondéré, recalculé à chaque entrée chiffrée.
 *
 * Un article est au magasin ou dans la dotation d'une personne (mécanicien, livreur, membre de l'équipe) : une
 * remise le fait passer du magasin à la dotation, un retour le ramène ; le mécanicien consomme sa dotation à la
 * clôture d'une panne.
 */
class SupplyRoom
{
    /** Le magasin de l'entreprise (créé au premier besoin) */
    public function store(int $companyId): SupplyLocation
    {
        return SupplyLocation::forCompany($companyId)->where('kind', SupplyLocation::STORE)->orderBy('id')->first()
            ?? SupplyLocation::create(['company_id' => $companyId, 'kind' => SupplyLocation::STORE, 'name' => 'Magasin']);
    }

    /** La dotation d'une personne (créée au premier besoin) */
    public function holder(User $user): SupplyLocation
    {
        return SupplyLocation::forCompany($user->company_id)->where('kind', SupplyLocation::HOLDER)->where('user_id', $user->id)->first()
            ?? SupplyLocation::create(['company_id' => $user->company_id, 'kind' => SupplyLocation::HOLDER, 'user_id' => $user->id]);
    }

    /**
     * Entrée : achat, don, récupération. Le prix d'achat, s'il est donné, entre dans le prix moyen de l'article.
     */
    public function receive(?User $actor, SupplyItem $item, int $quantity, ?int $unitCost = null, ?string $supplier = null, ?string $note = null, ?UploadedFile $receipt = null): SupplyMovement
    {
        $this->ensurePositive($quantity);

        return DB::transaction(function () use ($actor, $item, $quantity, $unitCost, $supplier, $note, $receipt) {
            $item = SupplyItem::forCompany($item->company_id)->lockForUpdate()->findOrFail($item->id);
            if ($unitCost !== null) {
                $held = max(0, (int) SupplyLevel::where('supply_item_id', $item->id)->sum('quantity'));
                $item->unit_cost = (int) round(($held * $item->unit_cost + $quantity * $unitCost) / ($held + $quantity));
                $item->save();
            }

            return $this->move($item, $this->store($item->company_id), SupplyMovementType::Receipt, $quantity, $actor, $note, [
                'unit_cost' => $unitCost,
                'supplier' => $this->text($supplier, 120),
                'receipt_path' => $receipt?->store("supplies/{$item->id}", 'local'),
            ]);
        });
    }

    /** Sortie du magasin : utilisé, monté sur un véhicule (le motif est demandé) */
    public function issue(?User $actor, SupplyItem $item, int $quantity, ?string $note): SupplyMovement
    {
        return $this->takeOut(SupplyMovementType::Issue, $actor, $item, $this->store($item->company_id), $quantity, $note);
    }

    /** Perte, casse ou vol : au magasin, ou dans la dotation d'une personne */
    public function lose(?User $actor, SupplyItem $item, int $quantity, ?string $note, ?User $holder = null): SupplyMovement
    {
        return $this->takeOut(SupplyMovementType::Loss, $actor, $item, $this->locationOf($item, $holder), $quantity, $note);
    }

    /**
     * Inventaire : la quantité comptée remplace la quantité au magasin (ou dans la dotation d'une personne). Rien
     * à corriger : pas de mouvement.
     */
    public function count(?User $actor, SupplyItem $item, int $counted, ?string $note = null, ?User $holder = null): ?SupplyMovement
    {
        if ($counted < 0) {
            throw new BusinessRuleException('La quantité comptée ne peut pas être négative.', 'quantity');
        }

        return DB::transaction(function () use ($actor, $item, $counted, $note, $holder) {
            $location = $this->locationOf($item, $holder);
            $delta = $counted - $this->lockedLevel($item, $location)->quantity;

            return $delta === 0 ? null : $this->move($item, $location, SupplyMovementType::Adjustment, $delta, $actor, $note ?? 'Inventaire', ['unit_cost' => $item->unit_cost]);
        });
    }

    /**
     * Remise à une personne : l'article sort du magasin et entre dans sa dotation.
     *
     * @return SupplyMovement le mouvement du côté de la dotation
     */
    public function handOver(?User $actor, SupplyItem $item, User $holder, int $quantity, ?string $note = null): SupplyMovement
    {
        $this->ensurePositive($quantity);
        if ($holder->status !== UserStatus::Active) {
            throw new BusinessRuleException("Le compte de {$holder->name} n'est pas actif.", 'user_id');
        }

        return $this->transfer(SupplyMovementType::Handover, $actor, $item, $this->store($item->company_id), $this->locationOf($item, $holder), $quantity, $note);
    }

    /**
     * Retour au magasin : l'article sort de la dotation de la personne.
     *
     * @return SupplyMovement le mouvement du côté du magasin
     */
    public function takeBack(?User $actor, SupplyItem $item, User $holder, int $quantity, ?string $note = null): SupplyMovement
    {
        $this->ensurePositive($quantity);

        return $this->transfer(SupplyMovementType::Return, $actor, $item, $this->locationOf($item, $holder), $this->store($item->company_id), $quantity, $note);
    }

    /** Pièce de la dotation du mécanicien utilisée sur une panne */
    public function consume(?User $actor, SupplyItem $item, User $holder, int $quantity, Repair $repair): SupplyMovement
    {
        $this->ensurePositive($quantity);

        return $this->move($item, $this->locationOf($item, $holder), SupplyMovementType::Consumption, -$quantity, $actor, $repair->title, [
            'unit_cost' => $item->unit_cost,
            'repair_id' => $repair->id,
        ]);
    }

    /** Quantité d'un article dans la dotation d'une personne */
    public function heldBy(SupplyItem $item, User $holder): int
    {
        return (int) SupplyLevel::where('supply_item_id', $item->id)->where('supply_location_id', $this->holder($holder)->id)->value('quantity');
    }

    /**
     * Recalcule les niveaux d'un article depuis le journal (contrôle ou réparation du cache).
     */
    public function rebuild(SupplyItem $item): void
    {
        DB::transaction(function () use ($item) {
            $totals = SupplyMovement::forCompany($item->company_id)->where('supply_item_id', $item->id)
                ->groupBy('supply_location_id')->selectRaw('supply_location_id, SUM(quantity_change) AS quantity')->get();
            foreach ($totals as $row) {
                SupplyLevel::updateOrCreate(
                    ['supply_item_id' => $item->id, 'supply_location_id' => $row->supply_location_id],
                    ['quantity' => (int) $row->quantity],
                );
            }
        });
    }

    /** Le magasin, ou la dotation de la personne (de la même entreprise, hors comptes clients) */
    private function locationOf(SupplyItem $item, ?User $holder): SupplyLocation
    {
        if ($holder === null) {
            return $this->store($item->company_id);
        }
        if ($holder->company_id !== $item->company_id || $holder->merchant_id !== null) {
            throw new BusinessRuleException('Cette personne ne fait pas partie de l\'entreprise.', 'user_id');
        }

        return $this->holder($holder);
    }

    private function transfer(SupplyMovementType $type, ?User $actor, SupplyItem $item, SupplyLocation $from, SupplyLocation $to, int $quantity, ?string $note): SupplyMovement
    {
        return DB::transaction(function () use ($type, $actor, $item, $from, $to, $quantity, $note) {
            $this->move($item, $from, $type, -$quantity, $actor, $note, ['unit_cost' => $item->unit_cost, 'counterpart_location_id' => $to->id]);

            return $this->move($item, $to, $type, $quantity, $actor, $note, ['unit_cost' => $item->unit_cost, 'counterpart_location_id' => $from->id]);
        });
    }

    private function takeOut(SupplyMovementType $type, ?User $actor, SupplyItem $item, SupplyLocation $location, int $quantity, ?string $note): SupplyMovement
    {
        $this->ensurePositive($quantity);
        if (blank($note)) {
            throw new BusinessRuleException('Indiquez le motif (pour quel véhicule, ce qui s\'est passé).', 'note');
        }

        return $this->move($item, $location, $type, -$quantity, $actor, $note, ['unit_cost' => $item->unit_cost]);
    }

    /**
     * @param  array<string, mixed>  $extra  unit_cost, supplier, receipt_path, counterpart_location_id, repair_id
     */
    private function move(SupplyItem $item, SupplyLocation $location, SupplyMovementType $type, int $change, ?User $actor, ?string $note, array $extra = []): SupplyMovement
    {
        return DB::transaction(function () use ($item, $location, $type, $change, $actor, $note, $extra) {
            $level = $this->lockedLevel($item, $location);
            $before = $level->quantity;
            if ($before + $change < 0) {
                throw new BusinessRuleException($location->isStore()
                    ? "Seulement {$before} {$item->unit}(s) en magasin : {$item->name}."
                    : "{$location->label()} n'a que {$before} {$item->unit}(s) : {$item->name}.", 'quantity');
            }
            $level->quantity = $before + $change;
            $level->save();

            $movement = SupplyMovement::create([
                'company_id' => $item->company_id,
                'supply_item_id' => $item->id,
                'supply_location_id' => $location->id,
                'type' => $type,
                'quantity_change' => $change,
                'quantity_after' => $level->quantity,
                'user_id' => $actor?->id,
                'note' => $this->text($note, 255),
                ...$extra,
            ]);
            if ($location->isStore()) {
                $this->alertIfLow($item, $before, $level->quantity);
            }

            return $movement;
        });
    }

    private function lockedLevel(SupplyItem $item, SupplyLocation $location): SupplyLevel
    {
        SupplyLevel::firstOrCreate(['supply_item_id' => $item->id, 'supply_location_id' => $location->id]);

        return SupplyLevel::query()->where('supply_item_id', $item->id)->where('supply_location_id', $location->id)
            ->lockForUpdate()->firstOrFail();
    }

    /**
     * Alerte quand le magasin passe sous le seuil, puis quand il tombe à zéro (une fois par franchissement).
     */
    private function alertIfLow(SupplyItem $item, int $before, int $after): void
    {
        $threshold = $item->low_stock_threshold;
        if ($threshold === null || ! $item->is_active) {
            return;
        }
        $crossedThreshold = $after <= $threshold && $before > $threshold;
        $ranOut = $after <= 0 && $before > 0;
        if (! $crossedThreshold && ! $ranOut) {
            return;
        }
        $title = $after <= 0 ? "Rupture au magasin : {$item->name}" : "Stock bas au magasin : {$item->name}";
        $body = "Il reste {$after} {$item->unit}(s) (seuil : {$threshold}).";

        DB::afterCommit(function () use ($item, $title, $body) {
            $team = User::forCompany($item->company_id)->where('status', 'active')->whereNull('merchant_id')->get()
                ->filter(fn (User $u) => ! $u->isCourier() && ! $u->isMechanic() && $u->can(Permission::SuppliesManage->value));
            if ($team->isNotEmpty()) {
                Notification::send($team, new SupplyAlert($item, $title, $body));
            }
        });
    }

    private function ensurePositive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException('La quantité doit être supérieure à zéro.', 'quantity');
        }
    }

    private function text(?string $value, int $max): ?string
    {
        return filled($value) ? mb_substr(trim($value), 0, $max) : null;
    }
}
