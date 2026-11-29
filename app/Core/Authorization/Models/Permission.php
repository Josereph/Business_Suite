<?php

namespace App\Core\Authorization\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Permiso del catálogo global (config/permissions.php).
 *
 * @property int $id
 * @property string $code
 * @property string $module
 * @property string $description
 */
class Permission extends Model
{
    protected $fillable = ['code', 'module', 'description'];
}
