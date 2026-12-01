<?php

namespace App\Core\Tenancy;

use App\Core\Support\HasPublicUlid;

/**
 * Registro de empresa con identificador público ULID (URL y API).
 */
abstract class TenantRecord extends TenantModel
{
    use HasPublicUlid;

    /** @var list<string> */
    protected $guarded = ['id', 'company_id', 'ulid'];
}
