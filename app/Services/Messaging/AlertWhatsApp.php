<?php

namespace App\Services\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Jobs\SendOutboundMessage;
use App\Models\OutboundMessage;
use App\Models\WhatsAppQrSession;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;

/**
 * WhatsApp des alertes : numéro WhatsApp ordinaire relié en scannant un QR code, qui envoie
 * seulement les alertes de la direction (zones, clients, livreurs). Envois espacés et plafonnés,
 * déconnexion signalée aux administrateurs. Sans connexion, l'appelant garde son moyen habituel.
 */
class AlertWhatsApp extends QrWhatsAppLine
{
    public function line(): string
    {
        return WhatsAppQrSession::ALERTS;
    }

    protected function config(): string
    {
        return 'messaging.qr';
    }

    /**
     * Simulation imposée par le serveur (WHATSAPP_DRIVER=log, préproduction) : les alertes ne partent pas
     * pour de vrai ; seul l'essai, envoyé au numéro de l'administrateur qui le demande, reste réel.
     */
    public static function simulated(OutboundMessage $message): bool
    {
        return config('messaging.whatsapp.driver') === 'log' && $message->event !== 'stats.alert_test';
    }

    /**
     * Confie un message à envoyer par le WhatsApp des alertes, à chaque numéro donné.
     * Messages espacés de quelques secondes et plafonnés à l'heure. Renvoie null si le
     * numéro n'est pas relié : l'appelant passe alors par son moyen habituel.
     *
     * @param  iterable<string|null>  $phones
     * @return list<OutboundMessage>|null
     */
    public function send(int $companyId, iterable $phones, string $text, string $event = 'stats.alert'): ?array
    {
        if (! $this->isConnected($companyId)) {
            return null;
        }

        [$min, $max] = config('messaging.qr.spacing', [4, 12]);
        $messages = [];

        foreach (collect($phones)->map(fn ($p) => PhoneNumber::normalize($p))->filter()->unique() as $to) {
            $hour = 'whatsapp-qr:sent:'.$companyId.':'.now()->format('YmdH');
            $sent = (int) Cache::get($hour, 0);
            $over = $sent >= (int) config('messaging.qr.max_per_hour', 30);

            $message = OutboundMessage::create([
                'company_id' => $companyId,
                'channel' => MessageChannel::WhatsApp,
                'via' => 'qr',
                'to' => $to,
                'recipient_type' => 'staff',
                'event' => $event,
                'body' => $text,
                'status' => $over ? MessageStatus::Failed : MessageStatus::Queued,
                'error' => $over ? 'Plafond horaire du WhatsApp des alertes atteint : message non envoyé.' : null,
                'failed_at' => $over ? now() : null,
            ]);
            $messages[] = $message;

            if ($over) {
                continue;
            }

            // Un message après l'autre, à quelques secondes d'intervalle (au hasard), même entre deux lots
            $slot = 'whatsapp-qr:next:'.$companyId;
            $at = max(now()->getTimestamp(), (int) Cache::get($slot, 0));
            Cache::put($slot, $at + random_int($min, $max), now()->addHour());
            Cache::put($hour, $sent + 1, now()->addHours(2));

            SendOutboundMessage::dispatch($message)->delay(max(0, $at - now()->getTimestamp()))->afterCommit();
        }

        return $messages;
    }

    /**
     * Message d'essai au numéro donné (bouton « Envoyer un essai »).
     *
     * @throws MessagingException
     */
    public function test(int $companyId, ?string $phone): OutboundMessage
    {
        if (! $this->isConnected($companyId)) {
            throw new MessagingException('Reliez d\'abord le WhatsApp des alertes en scannant le QR code.');
        }
        if (PhoneNumber::normalize($phone) === null) {
            throw new MessagingException('Ajoutez votre numéro de téléphone à votre compte pour recevoir l\'essai.');
        }

        return $this->send($companyId, [$phone], 'Essai : le WhatsApp des alertes est bien relié. Vous recevrez ici les alertes que vous avez réglées.', 'stats.alert_test')[0];
    }
}
