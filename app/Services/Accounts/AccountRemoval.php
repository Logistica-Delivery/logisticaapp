<?php

namespace App\Services\Accounts;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Api\V1\CourierFileController;
use App\Models\Courier;
use App\Models\User;
use App\Models\UserAccountEvent;
use App\Models\VehicleLease;
use App\Services\Couriers\ParcelCustody;
use App\Services\Finance\CourierCash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Suppression d'un compte (équipe, livreur, compte client), en deux niveaux :
 *  - sans aucun historique (compte créé par erreur, livreur qui n'a jamais roulé) : suppression définitive,
 *    le numéro et l'e-mail redeviennent libres ;
 *  - avec un historique (courses, argent, actions tracées « fait par ») : le compte est gardé mais anonymisé
 *    (nom remplacé, téléphone, e-mail, photo, pièce d'identité et positions effacés) et archivé, pour que
 *    les courses, la caisse, la paie et les statistiques restent justes.
 *
 * Est un historique toute ligne qui désigne le compte ou sa fiche livreur par une clé étrangère, sauf dans les
 * tables de DISPOSABLE (réglages et traces techniques sans valeur). Une table ajoutée plus tard compte donc
 * d'office comme historique : jamais de perte silencieuse.
 *
 * Refus, dans les deux cas, tant qu'il reste quelque chose à régler : courses en cours, colis ou argent en main,
 * gains non payés, fiche de paie à payer, location de véhicule en cours.
 */
class AccountRemoval
{
    public const DELETE = 'delete';

    public const ARCHIVE = 'archive';

    /** Tables sans valeur d'historique, par table visée : effacées (ou détachées) avec le compte */
    private const DISPOSABLE = [
        'users' => [
            // Pas la fiche mécanicien : ses réparations la désignent (un mécanicien est donc toujours archivé)
            'couriers.user_id', 'push_subscriptions.user_id', 'user_account_events.user_id',
            'department_user.user_id', 'connect_codes.user_id', 'phone_verifications.user_id',
        ],
        'couriers' => [
            'courier_locations.courier_id', 'courier_zone.courier_id', 'courier_rules.courier_id',
            'courier_absences.courier_id', 'courier_routines.courier_id', 'merchant_courier_preferences.courier_id',
            'billing_plan_courier.courier_id', 'pay_plans.courier_id', 'vehicles.courier_id',
        ],
    ];

    /** Libellés de l'historique montré avant la suppression */
    private const LABELS = [
        'order_assignments.courier_id' => 'courses attribuées',
        'courier_earnings.courier_id' => 'gains',
        'courier_advances.courier_id' => 'avances',
        'courier_payouts.courier_id' => 'fiches de paie',
        'courier_remittances.courier_id' => 'versements à la caisse',
        'cash_collections.courier_id' => 'encaissements',
        'order_expenses.courier_id' => 'frais de course',
        'courier_shifts.courier_id' => 'journées de service',
        'courier_ratings.courier_id' => 'notes reçues',
        'courier_messages.courier_id' => 'messages',
        'field_events.courier_id' => 'événements terrain',
        'return_handovers.courier_id' => 'remises de retours',
        'vehicle_assignments.courier_id' => 'attributions de véhicule',
        'vehicle_leases.courier_id' => 'locations de véhicule',
        'vehicle_checks.courier_id' => 'contrôles de véhicule',
        'offline_actions.user_id' => 'actions hors connexion',
        'orders.created_by' => 'courses créées',
    ];

    /** @var array<string, list<array{table: string, column: string}>>|null clés étrangères vers users et couriers */
    private ?array $references = null;

    public function __construct(private CourierCash $cash) {}

    /**
     * Ce que donnerait la suppression : mode (suppression définitive ou archivage), ce qui l'empêche, historique.
     *
     * @return array{mode: string, blockers: list<string>, history: list<array{label: string, count: int}>}
     */
    public function preview(User $user): array
    {
        $courier = $this->courier($user);
        $history = $this->history($user, $courier);

        return [
            'mode' => $history === [] ? self::DELETE : self::ARCHIVE,
            'blockers' => $this->blockers($courier),
            'history' => array_map(fn ($label, $count) => ['label' => $label, 'count' => $count], array_keys($history), $history),
        ];
    }

    /**
     * Supprime le compte, ou l'anonymise et l'archive s'il a un historique. Renvoie le mode appliqué.
     */
    public function remove(User $user, User $actor): string
    {
        $files = [];

        $mode = DB::transaction(function () use ($user, $actor, &$files) {
            // Verrou : deux suppressions simultanées, ou une course attribuée pendant la vérification
            $user = User::withoutGlobalScopes()->lockForUpdate()->findOrFail($user->id);
            if ($user->archived_at !== null) {
                throw new BusinessRuleException('Ce compte est déjà supprimé.');
            }
            $courier = $this->courier($user);
            if ($courier !== null) {
                Courier::withoutGlobalScopes()->whereKey($courier->id)->lockForUpdate()->first();
            }

            if ($blockers = $this->blockers($courier)) {
                throw new BusinessRuleException('Suppression impossible : '.implode(' ; ', $blockers).'.');
            }

            $files = $courier ? array_values(array_filter(array_map(fn ($column) => $courier->{$column}, CourierFileController::KINDS))) : [];

            if ($this->history($user, $courier) === []) {
                $this->destroy($user, $courier);

                return self::DELETE;
            }

            $this->archive($user, $courier, $actor);

            return self::ARCHIVE;
        });

        // Fichiers effacés une fois la transaction validée (une annulation les aurait perdus)
        if ($files !== []) {
            Storage::disk('local')->delete($files);
        }
        // Trace sans donnée personnelle (identifiants seulement)
        Log::info('Compte supprimé', ['user_id' => $user->id, 'mode' => $mode, 'by' => $actor->id]);

        return $mode;
    }

    /** @return list<string> ce qu'il faut régler avant de supprimer */
    public function blockers(?Courier $courier): array
    {
        if ($courier === null) {
            return [];
        }

        $out = [];
        $money = fn (int $amount) => number_format(abs($amount), 0, ',', "\u{202F}").' F';

        if ($n = $courier->activeAssignments()->count()) {
            $out[] = "{$n} course(s) en cours, à réattribuer";
        }
        if ($n = ParcelCustody::heldQuery()->where('held_by_courier_id', $courier->id)->count()) {
            $out[] = "{$n} colis encore en main, à faire rendre au dépôt";
        }
        $due = $this->cash->balance($courier)['due'];
        if ($due > 0) {
            $out[] = "il doit encore {$money($due)} à la caisse";
        } elseif ($due < 0) {
            $out[] = "la caisse lui doit encore {$money($due)}";
        }
        if ($unpaid = (int) $courier->earnings()->whereNull('payout_id')->sum('amount')) {
            $out[] = "{$money($unpaid)} de gains non payés, à mettre sur une fiche de paie";
        }
        if ($n = $courier->payouts()->where('status', 'draft')->count()) {
            $out[] = "{$n} fiche(s) de paie à payer ou annuler";
        }
        if (VehicleLease::withoutGlobalScopes()->where('courier_id', $courier->id)->where('status', 'active')->exists()) {
            $out[] = 'une location de véhicule en cours, à terminer';
        }

        return $out;
    }

    /**
     * Historique qui oblige à garder le compte : libellé => nombre de lignes.
     *
     * @return array<string, int>
     */
    private function history(User $user, ?Courier $courier): array
    {
        $out = [];
        $ids = ['users' => $user->id, 'couriers' => $courier?->id];

        foreach ($this->references() as $target => $references) {
            if ($ids[$target] === null) {
                continue;
            }
            foreach ($references as ['table' => $table, 'column' => $column]) {
                $key = "{$table}.{$column}";
                if (in_array($key, self::DISPOSABLE[$target], true)) {
                    continue;
                }
                $query = DB::table($table)->where($column, $ids[$target]);
                // Le compte lui-même n'est pas un historique
                if ($table === 'users') {
                    $query->where('id', '!=', $user->id);
                }
                if ($count = $query->count()) {
                    $label = self::LABELS[$key] ?? 'autres enregistrements ('.str_replace('_', ' ', $table).')';
                    $out[$label] = ($out[$label] ?? 0) + $count;
                }
            }
        }

        return $out;
    }

    /** Suppression définitive : le compte, sa fiche livreur et tout ce qui n'est pas un historique */
    private function destroy(User $user, ?Courier $courier): void
    {
        if ($courier !== null) {
            // Barème propre au livreur : effacé après la fiche (qui le désigne)
            $payPlans = DB::table('pay_plans')->where('courier_id', $courier->id)->pluck('id');
            $this->clear('couriers', $courier->id, except: ['pay_plans.courier_id']);
            DB::table('couriers')->where('id', $courier->id)->delete();
            DB::table('pay_plans')->whereIn('id', $payPlans)->delete();
        }

        $this->clear('users', $user->id, except: ['couriers.user_id']);
        $this->forgetMorphs($user);
        User::withoutGlobalScopes()->whereKey($user->id)->forceDelete();
    }

    /** Efface (ou détache, pour un véhicule du parc) les lignes sans valeur d'historique */
    private function clear(string $target, int $id, array $except): void
    {
        foreach (array_diff(self::DISPOSABLE[$target], $except) as $key) {
            [$table, $column] = explode('.', $key);
            $table === 'vehicles' || $table === 'courier_routines'
                ? DB::table($table)->where($column, $id)->update([$column => null])
                : DB::table($table)->where($column, $id)->delete();
        }
    }

    /** Archivage : le compte reste (historique), sans plus rien qui identifie la personne */
    private function archive(User $user, ?Courier $courier, User $actor): void
    {
        $label = $courier ? 'Livreur supprimé' : 'Compte supprimé';

        $user->forceFill([
            'name' => "{$label} n° {$user->id}",
            'phone' => null,
            'email' => null,
            'phone_verified_at' => null,
            'email_verified_at' => null,
            'password' => Str::random(64),
            'remember_token' => null,
            'status' => UserStatus::Suspended,
            'archived_at' => now(),
            'archived_by' => $actor->id,
        ])->save();

        $this->forgetMorphs($user, keepRoles: true);
        DB::table('push_subscriptions')->where('user_id', $user->id)->delete();
        DB::table('connect_codes')->where('user_id', $user->id)->delete();
        DB::table('department_user')->where('user_id', $user->id)->delete();
        DB::table('mechanics')->where('user_id', $user->id)->update(['is_available' => false, 'current_lat' => null, 'current_lng' => null]);
        // L'historique du compte garde les actions, plus les anciens noms
        UserAccountEvent::query()->withoutGlobalScopes()->where('user_id', $user->id)->where('action', UserAccountEvent::RENAMED)->update(['data' => null]);
        UserAccountEvent::record($user, $actor, UserAccountEvent::ARCHIVED);

        if ($courier !== null) {
            DB::table('couriers')->where('id', $courier->id)->update([
                'is_available' => false,
                'current_lat' => null,
                'current_lng' => null,
                'last_location_at' => null,
                'vehicle_plate' => null,
                'id_number' => null,
                'notes' => null,
                'photo_path' => null,
                'id_document_path' => null,
                'updated_at' => now(),
            ]);
            // Positions, zones, planning et préférences : plus de raison de les garder
            foreach (['courier_locations', 'courier_zone', 'courier_rules', 'courier_absences', 'merchant_courier_preferences'] as $table) {
                DB::table($table)->where('courier_id', $courier->id)->delete();
            }
            DB::table('courier_routines')->where('courier_id', $courier->id)->update(['courier_id' => null]);
            DB::table('vehicles')->where('courier_id', $courier->id)->update(['courier_id' => null]);
        }
    }

    /** Connexions, notifications et (sauf archivage) rôles du compte */
    private function forgetMorphs(User $user, bool $keepRoles = false): void
    {
        $type = $user->getMorphClass();
        DB::table('personal_access_tokens')->where('tokenable_type', $type)->where('tokenable_id', $user->id)->delete();
        DB::table('notifications')->where('notifiable_type', $type)->where('notifiable_id', $user->id)->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        if (! $keepRoles) {
            DB::table('model_has_roles')->where('model_type', $type)->where('model_id', $user->id)->delete();
            DB::table('model_has_permissions')->where('model_type', $type)->where('model_id', $user->id)->delete();
        }
    }

    private function courier(User $user): ?Courier
    {
        return Courier::withoutGlobalScopes()->where('user_id', $user->id)->first();
    }

    /**
     * Clés étrangères de la base vers users et couriers, lues dans le schéma (une fois par requête).
     *
     * @return array<string, list<array{table: string, column: string}>>
     */
    private function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }

        $out = ['users' => [], 'couriers' => []];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $fk) {
                if (isset($out[$fk['foreign_table']]) && count($fk['columns']) === 1) {
                    $out[$fk['foreign_table']][] = ['table' => $table, 'column' => $fk['columns'][0]];
                }
            }
        }

        return $this->references = $out;
    }
}
