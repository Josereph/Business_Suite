<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Base de los modelos de empresa: filtro obligatorio por company_id y
 * company_id nunca asignable en masa. Los servicios de negocio son los
 * únicos que crean y modifican estos registros.
 *
 * @property int $id
 * @property int $company_id
 */
abstract class TenantModel extends Model
{
    use BelongsToCompany;

    /** @var list<string> */
    protected $guarded = ['id', 'company_id'];
}
