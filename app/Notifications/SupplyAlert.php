<?php

namespace App\Notifications;

use App\Models\SupplyItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Magasin : article sous son seuil ou en rupture. Cloche et temps réel.
 */
class SupplyAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public SupplyItem $item,
        public string $title,
        public string $body,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'supply_low',
            'title' => $this->title,
            'body' => $this->body,
            'supply_item_id' => $this->item->id,
            'href' => '/admin/magasin?filtre=bas',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
