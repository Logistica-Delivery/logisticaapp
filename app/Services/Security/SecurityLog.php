<?php

namespace App\Services\Security;

use App\Enums\Role;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

/**
 * Écrit le journal de sécurité. Une panne du journal ne bloque jamais l'action elle-même (connexion, tarif…).
 */
class SecurityLog
{
    /** Heures où la connexion d'un administrateur est inhabituelle (fuseau de l'entreprise) */
    private const NIGHT_FROM = 22;

    private const NIGHT_TO = 5;

    /**
     * Connexion d'un administrateur. L'appareil est reconnu à l'identifiant que l'application y a rangé (en-tête
     * X-Device), dont seule l'empreinte est gardée. La toute première connexion relevée sert de point de départ : elle
     * n'est pas un « nouvel appareil ».
     */
    public function login(User $user): void
    {
        if ($user->primaryRole() !== Role::Admin) {
            return;
        }
        $this->safely(function () use ($user) {
            $id = mb_substr((string) request()->header('X-Device'), 0, 100);
            $device = $id === '' ? null : hash('sha256', $id);
            $before = SecurityEvent::where('user_id', $user->id)->where('type', SecurityEvent::LOGIN);
            $hour = now($user->company?->timezone ?: config('app.timezone', 'UTC'))->hour;

            SecurityEvent::create([
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'type' => SecurityEvent::LOGIN,
                'text' => 'Connexion depuis '.self::browser((string) request()->userAgent()),
                'data' => [
                    'device' => $device,
                    'new_device' => (clone $before)->exists() && ! (clone $before)->where('data->device', $device)->exists(),
                    'night' => $hour >= self::NIGHT_FROM || $hour < self::NIGHT_TO,
                ],
            ]);
        });
    }

    /** Modification sensible. La même, par la même personne, n'est écrite qu'une fois par heure. */
    public function change(?User $actor, string $type, string $text): void
    {
        $this->safely(function () use ($actor, $type, $text) {
            $line = ['company_id' => $actor?->company_id, 'user_id' => $actor?->id, 'type' => $type, 'text' => Str::limit($text, 190)];
            if (! SecurityEvent::where($line)->where('created_at', '>', now()->subHour())->exists()) {
                SecurityEvent::create($line);
            }
        });
    }

    /** « Chrome sur Android » : assez pour que la personne reconnaisse son appareil, sans garder toute la signature */
    public static function browser(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => 'un navigateur inconnu',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone ou iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $browser.($system ? " sur {$system}" : '');
    }

    private function safely(callable $write): void
    {
        try {
            $write();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
