<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Papier d'un contrat créé dans l'application (photo passée au scanner ou PDF) : contrat signé, avenant, bon de
 * commande, résiliation. Rattaché à un contrat de distribution ou de MAD, de stockage, ou à une location de véhicule.
 */
class ContractDocument extends Model
{
    use BelongsToCompany;

    /** Contrats qui reçoivent des papiers */
    public const TYPES = [
        'billing_plan' => BillingPlan::class,
        'storage' => StorageContract::class,
        'lease' => VehicleLease::class,
    ];

    public const KINDS = [
        'signed' => 'Contrat signé',
        'amendment' => 'Avenant',
        'order' => 'Bon de commande',
        'termination' => 'Résiliation',
        'other' => 'Autre papier',
    ];

    protected $fillable = ['company_id', 'contract_type', 'contract_id', 'kind', 'label', 'signed_on', 'client_visible', 'file_path', 'file_mime', 'original_path', 'file_meta', 'uploaded_by'];

    protected function casts(): array
    {
        return ['signed_on' => 'date:Y-m-d', 'client_visible' => 'boolean', 'file_meta' => 'array'];
    }

    protected static function booted(): void
    {
        // Papier supprimé : ses fichiers aussi
        static::deleted(fn (self $document) => Storage::disk('local')->delete(array_values(array_filter([$document->file_path, $document->original_path]))));
    }

    /** Type d'un contrat (billing_plan, storage, lease) */
    public static function typeOf(Model $contract): string
    {
        return array_search($contract::class, self::TYPES, true) ?: throw new \InvalidArgumentException('Ce contrat ne reçoit pas de papiers.');
    }

    /** Le contrat du papier, dans le périmètre de l'utilisateur connecté */
    public function contract(): ?Model
    {
        $class = self::TYPES[$this->contract_type] ?? null;

        return $class ? $class::query()->find($this->contract_id) : null;
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function name(): string
    {
        return $this->label ?: (self::KINDS[$this->kind] ?? 'Papier');
    }
}
