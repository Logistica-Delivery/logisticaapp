<?php

namespace App\Models\Concerns;

use App\Models\ContractDocument;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contrat qui reçoit des papiers (contrat signé, avenant…). Contrat supprimé : ses papiers et leurs fichiers aussi.
 */
trait HasContractDocuments
{
    public static function bootHasContractDocuments(): void
    {
        static::deleting(fn (self $contract) => $contract->documents()->get()->each->delete());
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ContractDocument::class, 'contract_id')->where('contract_type', ContractDocument::typeOf($this));
    }
}
