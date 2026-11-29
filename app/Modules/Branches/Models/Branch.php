<?php

namespace App\Modules\Branches\Models;

use App\Core\Support\HasPublicUlid;
use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Core\Tenancy\Models\Membership;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property string|null $address_line
 * @property string|null $department_code
 * @property string|null $municipality_code
 * @property string|null $district_code
 * @property string|null $phone
 * @property int|null $manager_membership_id
 * @property string $status
 * @property-read Membership|null $manager
 * @property-read Collection<int, PointOfSale> $pointsOfSale
 */
class Branch extends Model
{
    use BelongsToCompany, HasPublicUlid;

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    protected $fillable = ['code', 'name', 'address_line', 'department_code', 'municipality_code', 'district_code', 'phone', 'manager_membership_id'];

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** @return BelongsTo<Membership, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'manager_membership_id');
    }

    /** @return HasMany<PointOfSale, $this> */
    public function pointsOfSale(): HasMany
    {
        return $this->hasMany(PointOfSale::class);
    }
}
