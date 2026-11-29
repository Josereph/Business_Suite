<?php

namespace App\Core\Entitlements\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $monthly_price
 * @property bool $is_public
 * @property bool $is_active
 * @property int $trial_days
 * @property int $sort_order
 * @property-read Collection<int, Feature> $features
 */
class Plan extends Model
{
    protected $fillable = ['code', 'name', 'description', 'monthly_price', 'is_public', 'is_active', 'trial_days', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'monthly_price' => 'decimal:2',
        ];
    }

    /** @return BelongsToMany<Feature, $this> */
    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'plan_features')
            ->withPivot(['enabled', 'limit_value'])
            ->withTimestamps();
    }
}
