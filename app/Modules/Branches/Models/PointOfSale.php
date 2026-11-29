<?php

namespace App\Modules\Branches\Models;

use App\Core\Support\HasPublicUlid;
use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property string $status
 * @property-read Branch $branch
 */
class PointOfSale extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $table = 'points_of_sale';

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    protected $fillable = ['code', 'name'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
