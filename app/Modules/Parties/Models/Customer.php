<?php

namespace App\Modules\Parties\Models;

use App\Core\Tenancy\TenantRecord;
use App\Modules\Receivables\Models\Receivable;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends TenantRecord
{
    public const DOCUMENT_TYPES = ['DUI' => 'DUI', 'NIT' => 'NIT', 'PASAPORTE' => 'Pasaporte', 'OTRO' => 'Otro'];

    protected function casts(): array
    {
        return ['credit_enabled' => 'boolean'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function displayDocument(): ?string
    {
        return $this->document_number !== null ? trim(($this->document_type ?? '').' '.$this->document_number) : ($this->nit !== null ? 'NIT '.$this->nit : null);
    }

    /** @return HasMany<Receivable, $this> */
    public function receivables(): HasMany
    {
        return $this->hasMany(Receivable::class);
    }

    /** @return HasMany<CustomerNote, $this> */
    public function customerNotes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->latest('id');
    }
}
