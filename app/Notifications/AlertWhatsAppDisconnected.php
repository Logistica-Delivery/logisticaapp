<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\WhatsAppQrSession;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Numéro relié par QR code (alertes ou messages ordinaires) déconnecté depuis quelques minutes : cloche et e-mail des administrateurs,
 * avec le lien vers WhatsApp › Connexion pour scanner à nouveau le QR code.
 */
class AlertWhatsAppDisconnected extends Notification implements ShouldQueue
{
    use Queueable;

    public const HREF = '/admin/whatsapp';

    public function __construct(public WhatsAppQrSession $session) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['database', 'broadcast', 'mail'] : ['database', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $messages = $this->session->line === WhatsAppQrSession::MESSAGES;

        return [
            'kind' => 'whatsapp_qr',
            'title' => $messages ? 'WhatsApp par QR code déconnecté' : 'WhatsApp des alertes déconnecté',
            'body' => ($messages ? 'Les messages aux clients et aux destinataires ne partent plus par ce numéro' : 'Les alertes ne partent plus par ce numéro')
                .($this->session->phone ? " ({$this->session->phone})" : '')
                .'. Ouvrez WhatsApp › Connexion et scannez à nouveau le QR code avec le téléphone.',
            'href' => self::HREF,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $company = Company::find($this->session->company_id);

        return (new MailMessage)
            ->subject($data['title'])
            ->line($data['body'])
            ->line($this->session->line === WhatsAppQrSession::MESSAGES
                ? 'En attendant, les messages sont seulement inscrits dans la page Messages (ou partent par SMS si le repli est activé).'
                : 'En attendant, les alertes restent visibles dans la cloche de l\'application.')
            ->action('Scanner le QR code', $company ? $company->url(self::HREF) : url(self::HREF));
    }
}
