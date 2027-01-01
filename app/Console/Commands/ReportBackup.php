<?php

namespace App\Console\Commands;

use App\Models\SecurityEvent;
use Illuminate\Console\Command;

/**
 * Appelée par deploy/backup.sh à la fin de la sauvegarde de la nuit.
 */
class ReportBackup extends Command
{
    protected $signature = 'backup:report {--failed : La sauvegarde a échoué} {--offsite : Elle a été copiée hors du serveur}';

    protected $description = 'Note le résultat de la sauvegarde de la nuit (lu par Logistica Direction)';

    public function handle(): int
    {
        $ok = ! $this->option('failed');
        SecurityEvent::create([
            'type' => SecurityEvent::BACKUP,
            'text' => $ok ? 'Sauvegarde réussie' : 'Sauvegarde en échec',
            'data' => ['ok' => $ok, 'offsite' => $ok && $this->option('offsite')],
        ]);
        $this->info($ok ? 'Sauvegarde notée.' : 'Échec noté.');

        return self::SUCCESS;
    }
}
