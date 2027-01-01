<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;

/**
 * Dernier recours (dernier administrateur sans téléphone ni code de secours) : efface la double
 * authentification d'un compte depuis le serveur et ferme ses sessions.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'user:two-factor-reset
        {login : Téléphone ou e-mail du compte}';

    protected $description = 'Réinitialise la double authentification d\'un compte et le déconnecte de ses appareils';

    public function handle(TwoFactor $twoFactor): int
    {
        $login = trim((string) $this->argument('login'));
        $phone = PhoneNumber::normalize($login);
        $user = User::query()
            ->where(fn ($q) => $q->where('email', mb_strtolower($login))->when($phone, fn ($q) => $q->orWhere('phone', $phone)))
            ->first();

        if ($user === null) {
            $this->error("Aucun compte « {$login} ».");

            return self::FAILURE;
        }
        if (! $user->hasTwoFactor()) {
            $this->info("La double authentification n'est pas activée pour {$user->name}.");

            return self::SUCCESS;
        }
        if (! confirm("Réinitialiser la double authentification de {$user->name} ?", default: false)) {
            return self::FAILURE;
        }

        $twoFactor->reset($user, null);
        $this->info("Double authentification réinitialisée pour {$user->name}. Ses appareils sont déconnectés ; elle sera redemandée à sa prochaine connexion si son rôle l'impose.");

        return self::SUCCESS;
    }
}
