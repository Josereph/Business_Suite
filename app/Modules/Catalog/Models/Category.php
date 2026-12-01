<?php

namespace App\Modules\Catalog\Models;

use App\Core\Tenancy\TenantRecord;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Category extends TenantRecord
{
    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }
}
