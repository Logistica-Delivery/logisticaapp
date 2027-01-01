<?php

namespace App\Services\Auth;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\UserAccountEvent;
use App\Support\Totp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Double authentification de l'équipe : application d'authentification (code à 6 chiffres)
 * et 10 codes de secours à usage unique. Voir docs/SECURITE.md.
 */
class TwoFactor
{
    /** Durée du défi entre le mot de passe et le code */
    public const CHALLENGE_MINUTES = 5;

    /** Codes faux acceptés par défi, puis il faut redonner son mot de passe */
    public const MAX_ATTEMPTS = 5;

    public const RECOVERY_CODES = 10;

    /**
     * Mot de passe (ou lien) accepté, code encore à donner : un défi à usage unique, gardé 5 minutes.
     * Seule son empreinte est gardée en cache.
     */
    public function challenge(User $user, string $device): string
    {
        $token = Str::random(64);
        Cache::put(self::key($token), ['user_id' => $user->id, 'device' => $device, 'attempts' => 0], now()->addMinutes(self::CHALLENGE_MINUTES));

        return $token;
    }

    /**
     * Code du défi : rend le compte et l'appareil si le code est bon. Code faux : erreur, défi épuisé
     * après 5 essais. Le défi ne sert qu'une fois.
     *
     * @return array{0: User, 1: string}
     */
    public function answer(string $token, string $code): array
    {
        $key = self::key($token);
        $state = Cache::get($key);
        $user = $state ? User::query()->find($state['user_id']) : null;
        if ($user === null || ! $user->hasTwoFactor()) {
            throw new BusinessRuleException('La vérification a expiré. Reconnectez-vous.');
        }
        if (! $user->isActive()) {
            Cache::forget($key);
            throw new BusinessRuleException('Compte suspendu. Contactez votre administrateur.');
        }

        if (! $this->check($user, $code)) {
            $state['attempts']++;
            if ($state['attempts'] >= self::MAX_ATTEMPTS) {
                Cache::forget($key);
                throw new BusinessRuleException('Trop de codes incorrects. Reconnectez-vous avec votre mot de passe.');
            }
            Cache::put($key, $state, now()->addMinutes(self::CHALLENGE_MINUTES));
            throw new BusinessRuleException('Code incorrect. Vérifiez l\'heure de votre téléphone ou utilisez un code de secours.');
        }

        Cache::forget($key);

        return [$user, $state['device']];
    }

    /**
     * Code de l'application (6 chiffres) ou code de secours (rayé après usage).
     */
    public function check(User $user, string $code): bool
    {
        $code = trim($code);
        if (! $user->hasTwoFactor()) {
            return false;
        }

        if (preg_match('/^\d[\d\s]*$/', $code)) {
            return $this->checkTotp($user, $code);
        }

        return $this->useRecoveryCode($user, $code);
    }

    /** Début de l'activation : nouveau secret, pas encore actif tant qu'un premier code ne l'a pas confirmé */
    public function start(User $user): array
    {
        if (! $user->isStaff()) {
            throw new BusinessRuleException('La double authentification est réservée aux comptes de l\'équipe.');
        }
        if ($user->hasTwoFactor()) {
            throw new BusinessRuleException('La double authentification est déjà activée sur ce compte.');
        }

        $secret = Totp::secret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        $issuer = $user->company?->name ?: config('app.name');

        return [
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, $issuer, $user->email ?: (string) $user->phone),
        ];
    }

    /**
     * Premier code juste : la double authentification est active. Rend les codes de secours, montrés une seule fois.
     *
     * @return list<string>
     */
    public function confirm(User $user, string $code): array
    {
        if ($user->hasTwoFactor()) {
            throw new BusinessRuleException('La double authentification est déjà activée sur ce compte.');
        }
        if (! $user->two_factor_secret) {
            throw new BusinessRuleException('Commencez par scanner le QR code.');
        }

        $step = Totp::verify($user->two_factor_secret, $code);
        if ($step === null) {
            throw new BusinessRuleException('Code incorrect. Vérifiez l\'heure de votre téléphone et réessayez.');
        }

        $codes = self::newRecoveryCodes();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => self::hashes($codes),
        ])->save();
        UserAccountEvent::record($user, $user, UserAccountEvent::TWO_FACTOR_ENABLED);

        return $codes;
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user, string $code): array
    {
        if (! $this->check($user, $code)) {
            throw new BusinessRuleException('Code incorrect.');
        }

        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => self::hashes($codes)])->save();
        UserAccountEvent::record($user, $user, UserAccountEvent::TWO_FACTOR_CODES_RENEWED);

        return $codes;
    }

    /** Désactivée par la personne elle-même, avec un code : impossible si son rôle l'impose */
    public function disable(User $user, string $code): void
    {
        if ($user->requiresTwoFactor()) {
            throw new BusinessRuleException('La double authentification est obligatoire pour votre rôle.');
        }
        if (! $this->check($user, $code)) {
            throw new BusinessRuleException('Code incorrect.');
        }

        self::clear($user);
        UserAccountEvent::record($user, $user, UserAccountEvent::TWO_FACTOR_DISABLED);
    }

    /**
     * Téléphone perdu : un administrateur (ou la commande du serveur) efface la double authentification
     * du compte et ferme ses sessions. La personne la réactive à sa prochaine connexion si son rôle l'impose.
     */
    public function reset(User $user, ?User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            self::clear($user);
            $user->tokens()->delete();
            UserAccountEvent::record($user, $actor, UserAccountEvent::TWO_FACTOR_RESET);
        });
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    private function checkTotp(User $user, string $code): bool
    {
        // Verrou : deux requêtes simultanées ne valident pas le même code
        return DB::transaction(function () use ($user, $code) {
            $fresh = User::query()->lockForUpdate()->find($user->id);
            $step = Totp::verify($fresh->two_factor_secret, $code, $fresh->two_factor_last_step);
            if ($step === null) {
                return false;
            }
            $fresh->forceFill(['two_factor_last_step' => $step])->save();
            $user->two_factor_last_step = $step;

            return true;
        });
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $hash = self::hash($code);

        return DB::transaction(function () use ($user, $hash) {
            $fresh = User::query()->lockForUpdate()->find($user->id);
            $left = $fresh->two_factor_recovery_codes ?? [];
            $index = array_search($hash, $left, true);
            if ($index === false) {
                return false;
            }
            unset($left[$index]);
            $fresh->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();
            $user->two_factor_recovery_codes = array_values($left);
            UserAccountEvent::record($fresh, $fresh, UserAccountEvent::TWO_FACTOR_RECOVERY_USED, ['left' => count($left)]);

            return true;
        });
    }

    private static function clear(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /** @return list<string> codes « abcde-12345 », faciles à recopier */
    private static function newRecoveryCodes(): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $part = fn () => implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 5)));

        return array_map(fn () => $part().'-'.$part(), range(1, self::RECOVERY_CODES));
    }

    /** @param  list<string>  $codes */
    private static function hashes(array $codes): array
    {
        return array_map(self::hash(...), $codes);
    }

    private static function hash(string $code): string
    {
        return hash('sha256', strtolower(str_replace([' ', '-'], '', trim($code))));
    }

    private static function key(string $token): string
    {
        return 'two-factor-challenge:'.hash('sha256', $token);
    }
}
