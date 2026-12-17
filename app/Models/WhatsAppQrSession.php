<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Numéro WhatsApp relié en scannant un QR code : dernier état connu de la session.
 * « alerts » : alertes des administrateurs ; « messages » : messages ordinaires (clients, destinataires).
 */
class WhatsAppQrSession extends Model
{
    use BelongsToCompany;

    protected $table = 'whatsapp_qr_sessions';

    protected $fillable = [
        'company_id', 'line', 'status', 'phone', 'name', 'connected_at', 'disconnected_at', 'checked_at', 'warned_at', 'last_error',
    ];

    protected $attributes = ['status' => 'disconnected', 'line' => self::ALERTS];

    public const ALERTS = 'alerts';

    public const MESSAGES = 'messages';

    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'disconnected_at' => 'datetime',
            'checked_at' => 'datetime',
            'warned_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public static function forCompanyId(int $companyId, string $line = self::ALERTS): self
    {
        return static::forCompany($companyId)->firstOrNew(['company_id' => $companyId, 'line' => $line]);
    }
}
