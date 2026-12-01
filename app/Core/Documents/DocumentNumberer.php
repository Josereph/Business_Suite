<?php

namespace App\Core\Documents;

use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Numeración por empresa, sucursal y tipo de documento (Fase 0 §4:
 * "asignado con bloqueo"). Debe llamarse dentro de la transacción del
 * documento: si este se revierte, el número también. Sin huecos por ventas
 * fallidas y sin duplicados entre cajas concurrentes.
 */
class DocumentNumberer
{
    public function __construct(private readonly CompanyContext $context) {}

    public function next(int $branchId, string $docType): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La numeración debe asignarse dentro de una transacción.');
        }

        $companyId = $this->context->companyId();

        DB::table('document_sequences')->insertOrIgnore([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'doc_type' => $docType,
            'next_number' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('document_sequences')
            ->where('company_id', $companyId)->where('branch_id', $branchId)->where('doc_type', $docType)
            ->lockForUpdate()->first(['id', 'next_number']);

        if ($row === null) {
            throw new LogicException('No se pudo reservar la numeración.');
        }

        DB::table('document_sequences')->where('id', $row->id)->update(['next_number' => $row->next_number + 1, 'updated_at' => now()]);

        return (int) $row->next_number;
    }
}
