<?php

namespace App\Services\Security;

use App\Enums\Role;
use App\Models\Company;
use App\Models\MerchantPaymentMethodEvent;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\UserAccountEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * État « Sécurité et données » pour Logistica Direction : sauvegardes, comptes protégés, connexions inhabituelles et
 * modifications sensibles. Jamais de numéro, d'adresse, d'empreinte d'appareil ni d'ancien ou de nouveau prix.
 */
class SecurityReport
{
    /** La sauvegarde part chaque nuit à la même heure ; deux heures de marge pour sa durée */
    private const BACKUP_LATE_HOURS = 26;

    private const DAYS = 30;

    private const MAX_LINES = 100;

    /** @return array<string, mixed> */
    public function build(Company $company): array
    {
        $since = CarbonImmutable::now()->subDays(self::DAYS);

        return [
            'days' => self::DAYS,
            'backup' => $this->backup(),
            'accounts' => $this->accounts($company),
            'logins' => $this->logins($company, $since),
            'changes' => $this->changes($company, $since),
        ];
    }

    /**
     * unknown : aucune sauvegarde n'a encore été signalée ; failed : la dernière a échoué ; late : aucune réussie depuis 26 h.
     *
     * @return array<string, mixed>
     */
    private function backup(): array
    {
        $events = SecurityEvent::where('type', SecurityEvent::BACKUP);
        $last = (clone $events)->latest('created_at')->latest('id')->first();
        $good = (clone $events)->where('data->ok', true)->latest('created_at')->latest('id')->first();

        return [
            'status' => match (true) {
                $last === null => 'unknown',
                ! $last->data['ok'] => 'failed',
                $good->created_at->lt(now()->subHours(self::BACKUP_LATE_HOURS)) => 'late',
                default => 'ok',
            },
            'last_at' => $good?->created_at->toIso8601String(),
            'offsite' => (bool) ($good?->data['offsite'] ?? false),
        ];
    }

    /** @return array<string, int> */
    private function accounts(Company $company): array
    {
        $staff = User::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereNull('merchant_id')->where('status', 'active')
            ->with('roles')->get()->filter(fn (User $u) => $u->isStaff());
        $admins = $staff->filter(fn (User $u) => $u->primaryRole() === Role::Admin);
        $protected = fn (Collection $users) => $users->filter(fn (User $u) => $u->hasTwoFactor())->count();

        return ['staff' => $staff->count(), 'staff_protected' => $protected($staff), 'admins' => $admins->count(), 'admins_protected' => $protected($admins)];
    }

    /** @return list<array<string, mixed>> */
    private function logins(Company $company, CarbonImmutable $since): array
    {
        return SecurityEvent::where('company_id', $company->id)->where('type', SecurityEvent::LOGIN)->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->where('data->new_device', true)->orWhere('data->night', true))
            ->with('user:id,name')->latest('created_at')->latest('id')->limit(self::MAX_LINES)->get()
            ->map(fn (SecurityEvent $e) => [
                'key' => "login:{$e->id}",
                'at' => $e->created_at->toIso8601String(),
                'who' => $e->user?->name,
                'text' => $e->text,
                'new_device' => (bool) $e->data['new_device'],
                'night' => (bool) $e->data['night'],
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function changes(Company $company, CarbonImmutable $since): array
    {
        $line = fn (string $key, string $type, $at, ?string $who, string $text) => ['key' => $key, 'type' => $type, 'at' => $at->toIso8601String(), 'who' => $who, 'text' => $text];

        $journal = SecurityEvent::where('company_id', $company->id)->whereIn('type', [SecurityEvent::RATES, SecurityEvent::RIGHTS, SecurityEvent::PAYMENT])
            ->where('created_at', '>=', $since)->with('user:id,name')->latest('created_at')->limit(self::MAX_LINES)->get()
            ->map(fn (SecurityEvent $e) => $line("change:{$e->id}", $e->type, $e->created_at, $e->user?->name, $e->text));

        // Droits et protection des comptes de l'équipe : historique déjà tenu par Logistica
        $rights = UserAccountEvent::where('company_id', $company->id)->where('created_at', '>=', $since)
            ->whereIn('action', [UserAccountEvent::ROLE_CHANGED, UserAccountEvent::RIGHTS_CHANGED, UserAccountEvent::TWO_FACTOR_DISABLED, UserAccountEvent::TWO_FACTOR_RESET])
            ->with('actor:id,name')->latest('created_at')->limit(self::MAX_LINES)->get();
        $names = User::query()->withoutGlobalScopes()->whereIn('id', $rights->pluck('user_id'))->pluck('name', 'id');
        $rights = $rights->map(fn (UserAccountEvent $e) => $line("account:{$e->id}", SecurityEvent::RIGHTS, $e->created_at, $e->actor?->name,
            ($names[$e->user_id] ?? 'Compte supprimé').' : '.$e->text()));

        // Moyens de paiement des clients changés par l'équipe (un client qui change les siens est contrôlé par la caisse)
        $payments = MerchantPaymentMethodEvent::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('created_at', '>=', $since)
            ->where('by_merchant', false)->whereIn('action', ['added', 'updated', 'removed'])->with('user:id,name')->latest('created_at')->limit(self::MAX_LINES)->get();
        $merchants = $company->merchants()->withoutGlobalScopes()->whereIn('id', $payments->pluck('merchant_id'))->pluck('business_name', 'id');
        $payments = $payments->map(fn (MerchantPaymentMethodEvent $e) => $line("method:{$e->id}", SecurityEvent::PAYMENT, $e->created_at, $e->user?->name,
            'Moyen de paiement '.['added' => 'ajouté', 'updated' => 'changé', 'removed' => 'retiré'][$e->action].' : '.($merchants[$e->merchant_id] ?? 'un client')));

        return $journal->concat($rights)->concat($payments)->sortByDesc('at')->take(self::MAX_LINES)->values()->all();
    }
}
