<?php

namespace App\Core\Entitlements\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type boolean|limit
 * @property string|null $description
 */
class Feature extends Model
{
    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_LIMIT = 'limit';

    protected $fillable = ['code', 'name', 'type', 'description'];
}
