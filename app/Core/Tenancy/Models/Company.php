<?php

namespace App\Core\Tenancy\Models;

use App\Core\Entitlements\Models\Subscription;
use App\Core\Support\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Empresa (tenant). No lleva BelongsToCompany: es la raíz del aislamiento.
 *
 * @property int $id
 * @property string $ulid
 * @property string $trade_name
 * @property string|null $legal_name
 * @property string|null $nit
 * @property string|null $nrc
 * @property string|null $economic_activity_code
 * @property string|null $economic_activity
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address_line
 * @property string|null $department_code
 * @property string|null $municipality_code
 * @property string|null $district_code
 * @property string $country_code
 * @property string $currency
 * @property string $timezone
 * @property string $date_format
 * @property string $locale
 * @property bool $prices_include_tax
 * @property string|null $logo_path
 * @property string $status
 */
class Company extends Model
{
    use HasPublicUlid;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /** Campos que la propia empresa puede editar (los demás los fija el sistema). */
    public const EDITABLE = [
        'trade_name', 'legal_name', 'nit', 'nrc', 'economic_activity_code', 'economic_activity',
        'email', 'phone', 'address_line', 'department_code', 'municipality_code', 'district_code',
        'timezone', 'date_format', 'prices_include_tax',
    ];

    protected $fillable = self::EDITABLE;

    protected function casts(): array
    {
        return ['prices_include_tax' => 'boolean'];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }
}
