<?php

namespace App\Console\Commands;

use App\Models\WhatsAppQrSession;
use App\Services\Messaging\AlertWhatsApp;
use App\Services\Messaging\MessagesWhatsApp;
use Illuminate\Console\Command;

class WatchAlertWhatsApp extends Command
{
    protected $signature = 'whatsapp-qr:watch';

    protected $description = 'Numéros WhatsApp reliés par QR code (alertes, messages) : état relu, session relancée, administrateurs prévenus d\'une déconnexion';

    public function handle(AlertWhatsApp $alerts, MessagesWhatsApp $messages): int
    {
        foreach ([$alerts, $messages] as $line) {
            if (! $line->available()) {
                continue;
            }

            WhatsAppQrSession::withoutGlobalScopes()
                ->where('line', $line->line())
                ->where(fn ($q) => $q->whereNotNull('connected_at')->orWhereNotNull('disconnected_at'))
                ->pluck('company_id')
                ->each(fn (int $companyId) => $line->watch($companyId));
        }

        return self::SUCCESS;
    }
}
