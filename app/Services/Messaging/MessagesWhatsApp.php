<?php

namespace App\Services\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Jobs\SendOutboundMessage;
use App\Models\OutboundMessage;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppQrSession;
use App\Services\Messaging\Gateways\WahaClient;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;

/**
 * Messages ordinaires par QR code : numéro WhatsApp à part, relié en scannant un QR code (conteneur
 * « whatsapp-qr-messages »), qui envoie les messages automatiques aux clients et aux destinataires
 * quand la connexion officielle (Meta) n'est pas branchée. Texte du modèle envoyé tel quel, sans
 * approbation. Envois espacés et plafonnés ; au-delà du plafond, le SMS de repli prend le relais.
 * La connexion officielle reste prioritaire dès qu'elle est branchée.
 */
class MessagesWhatsApp extends QrWhatsAppLine
{
    public const VIA = 'qr_messages';

    public function __construct()
    {
        parent::__construct(WahaClient::messages());
    }

    public function line(): string
    {
        return WhatsAppQrSession::MESSAGES;
    }

    protected function config(): string
    {
        return 'messaging.qr_messages';
    }

    public function client(): WahaClient
    {
        return $this->waha;
    }

    /**
     * Les messages automatiques de l'entreprise partent par ce numéro : envois réels autorisés par le
     * serveur, connexion officielle pas branchée et numéro relié.
     */
    public function inUse(int $companyId): bool
    {
        return config('messaging.whatsapp.driver') === 'auto'
            && ! WhatsAppAccount::forCompanyId($companyId)?->isLive()
            && $this->isConnected($companyId);
    }

    /**
     * Simulation imposée par le serveur (WHATSAPP_DRIVER=log, préproduction) : seul l'essai,
     * envoyé au numéro de l'administrateur qui le demande, part pour de vrai.
     */
    public static function simulated(OutboundMessage $message): bool
    {
        return config('messaging.whatsapp.driver') === 'log' && $message->recipient_type !== 'test';
    }

    /**
     * Confie à la file d'attente un message WhatsApp automatique (modèle) : par ce numéro quand il est
     * utilisé, un message après l'autre à quelques secondes d'intervalle ; sinon par le moyen habituel.
     */
    public function dispatch(OutboundMessage $message): void
    {
        if ($message->channel !== MessageChannel::WhatsApp || $message->via !== null || ! $this->inUse($message->company_id)) {
            SendOutboundMessage::dispatch($message)->afterCommit();

            return;
        }

        $this->queue($message);
    }

    /**
     * Message d'essai au numéro donné (bouton « M'envoyer un essai »).
     *
     * @throws MessagingException
     */
    public function test(int $companyId, ?string $phone): OutboundMessage
    {
        if (! $this->isConnected($companyId)) {
            throw new MessagingException('Reliez d\'abord le numéro en scannant le QR code.');
        }
        $to = PhoneNumber::normalize($phone);
        if ($to === null) {
            throw new MessagingException('Ajoutez votre numéro de téléphone à votre compte pour recevoir l\'essai.');
        }

        $message = OutboundMessage::create([
            'company_id' => $companyId,
            'channel' => MessageChannel::WhatsApp,
            'to' => $to,
            'recipient_type' => 'test',
            'event' => 'whatsapp.qr_test',
            'body' => 'Essai : le numéro WhatsApp relié par QR code fonctionne. Les messages automatiques aux clients et aux destinataires peuvent partir par ce numéro.',
            'status' => MessageStatus::Queued,
        ]);

        $this->queue($message);

        return $message;
    }

    /**
     * Espacement et plafond horaire, pour rester discret auprès de WhatsApp.
     */
    private function queue(OutboundMessage $message): void
    {
        $companyId = $message->company_id;
        [$min, $max] = config('messaging.qr_messages.spacing', [3, 8]);
        $hour = 'whatsapp-qr-messages:sent:'.$companyId.':'.now()->format('YmdH');
        $sent = (int) Cache::get($hour, 0);

        $message->via = self::VIA;

        if ($sent >= (int) config('messaging.qr_messages.max_per_hour', 120)) {
            $message->save();
            $message->advanceTo(MessageStatus::Failed, 'Plafond horaire du WhatsApp par QR code atteint : message non envoyé par WhatsApp.');
            app(Messenger::class)->fallbackToSms($message);

            return;
        }

        $message->save();

        $slot = 'whatsapp-qr-messages:next:'.$companyId;
        $at = max(now()->getTimestamp(), (int) Cache::get($slot, 0));
        Cache::put($slot, $at + random_int($min, $max), now()->addHour());
        Cache::put($hour, $sent + 1, now()->addHours(2));

        SendOutboundMessage::dispatch($message)->delay(max(0, $at - now()->getTimestamp()))->afterCommit();
    }
}
