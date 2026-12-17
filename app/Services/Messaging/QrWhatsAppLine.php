<?php

namespace App\Services\Messaging;

use App\Enums\Role;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Models\WhatsAppQrSession;
use App\Notifications\AlertWhatsAppDisconnected;
use App\Services\Messaging\Gateways\WahaClient;
use Illuminate\Support\Facades\Notification;

/**
 * Numéro WhatsApp ordinaire relié en scannant un QR code (conteneur WAHA) : connexion, état,
 * déconnexion, surveillance. Deux numéros, chacun dans son conteneur : alertes des administrateurs
 * (AlertWhatsApp) et messages ordinaires (MessagesWhatsApp).
 */
abstract class QrWhatsAppLine
{
    public function __construct(protected readonly WahaClient $waha) {}

    /** « alerts » ou « messages » (colonne line de whatsapp_qr_sessions) */
    abstract public function line(): string;

    /** Clé de configuration (messaging.qr ou messaging.qr_messages) */
    abstract protected function config(): string;

    /**
     * Message d'essai au numéro donné (bouton « M'envoyer un essai »).
     *
     * @throws MessagingException
     */
    abstract public function test(int $companyId, ?string $phone): OutboundMessage;

    public function available(): bool
    {
        return $this->waha->configured();
    }

    public function session(int $companyId): WhatsAppQrSession
    {
        return WhatsAppQrSession::forCompanyId($companyId, $this->line());
    }

    /**
     * État à afficher dans WhatsApp › Connexion, relu auprès du service.
     *
     * @return array{available: bool, status: string, phone: ?string, name: ?string, connected_at: mixed, qr: ?string, error: ?string}
     */
    public function state(int $companyId): array
    {
        $session = $this->session($companyId);
        $qr = null;

        if ($this->available()) {
            try {
                $session = $this->refresh($companyId);
                $qr = $session->status === 'scanning' ? $this->waha->qr() : null;
            } catch (MessagingException $e) {
                $session->last_error = $e->getMessage();
            }
        }

        return [
            'available' => $this->available(),
            'status' => $session->status,
            'phone' => $session->phone,
            'name' => $session->name,
            'connected_at' => $session->connected_at,
            'qr' => $qr,
            'error' => $session->last_error,
        ];
    }

    /**
     * Lance la connexion : la session démarre et affiche un QR code à scanner avec le téléphone.
     *
     * @throws MessagingException
     */
    public function connect(int $companyId): void
    {
        $this->waha->start();
        $this->refresh($companyId);
    }

    /**
     * Délie le numéro : les messages repartent par le moyen habituel.
     *
     * @throws MessagingException
     */
    public function disconnect(int $companyId): void
    {
        $this->waha->logout();
        $this->session($companyId)->fill([
            'status' => 'disconnected', 'phone' => null, 'name' => null, 'connected_at' => null,
            'disconnected_at' => null, 'warned_at' => null, 'last_error' => null, 'checked_at' => now(),
        ])->save();
    }

    /**
     * Relit l'état de la session auprès du service et l'enregistre.
     *
     * @throws MessagingException
     */
    public function refresh(int $companyId): WhatsAppQrSession
    {
        $session = $this->session($companyId);
        $info = $this->waha->info();

        $wasConnected = $session->isConnected();
        $status = match ($info['status']) {
            'WORKING' => 'connected',
            // Redémarrage du service : la session reprend d'elle-même, sans nouveau scan
            'STARTING' => $wasConnected ? 'connected' : 'scanning',
            'SCAN_QR_CODE' => 'scanning',
            default => 'disconnected',
        };
        $session->fill(['status' => $status, 'checked_at' => now(), 'last_error' => null]);

        if ($status === 'connected') {
            $session->fill([
                'phone' => $info['phone'] ?? $session->phone,
                'name' => $info['name'] ?? $session->name,
                'connected_at' => $wasConnected ? $session->connected_at : now(),
                'disconnected_at' => null,
                'warned_at' => null,
            ]);
        } elseif ($wasConnected) {
            // Session perdue (téléphone délié, WhatsApp mis à jour…) : l'heure sert à prévenir les administrateurs
            $session->disconnected_at = now();
        }

        $session->save();

        return $session;
    }

    public function isConnected(int $companyId): bool
    {
        return $this->available() && $this->session($companyId)->isConnected();
    }

    /**
     * Surveillance (toutes les 5 minutes) : relit l'état, relance une session arrêtée et prévient
     * une fois les administrateurs quand le numéro est déconnecté depuis quelques minutes.
     */
    public function watch(int $companyId): void
    {
        $session = $this->session($companyId);
        if (! $session->exists || ($session->connected_at === null && $session->disconnected_at === null)) {
            return;
        }

        try {
            $session = $this->refresh($companyId);
            // Service redémarré sans reprendre la session : relance (la connexion revient sans nouveau scan)
            if ($session->status === 'disconnected' && $session->disconnected_at !== null) {
                $this->waha->start();
            }
        } catch (MessagingException $e) {
            // Service injoignable : compté comme une déconnexion
            $session->forceFill([
                'status' => 'disconnected',
                'last_error' => $e->getMessage(),
                'checked_at' => now(),
                'disconnected_at' => $session->disconnected_at ?? now(),
            ])->save();
        }

        $lost = ! $session->isConnected() && $session->disconnected_at !== null && $session->warned_at === null
            && $session->disconnected_at->lte(now()->subMinutes((int) config($this->config().'.warn_after', 10)));

        if ($lost) {
            $session->forceFill(['warned_at' => now()])->save();
            $admins = User::query()->where('company_id', $companyId)->whereNull('merchant_id')
                ->where('status', 'active')->role(Role::Admin->value)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new AlertWhatsAppDisconnected($session));
            }
        }
    }
}
