<?php

namespace App\Core\Entitlements\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Excepción autorizada sobre el plan de una empresa (con motivo y vencimiento).
 *
 * @property int $id
 * @property int $company_id
 * @property int $feature_id
 * @property bool $enabled
 * @property int|null $limit_value
 * @property string $reason
 * @property Carbon|null $expires_at
 */
class CompanyFeatureOverride extends Model
{
    use BelongsToCompany;

    protected $fillable = ['feature_id', 'enabled', 'limit_value', 'reason', 'expires_at', 'granted_by_user_id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'expires_at' => 'datetime'];
    }
}
