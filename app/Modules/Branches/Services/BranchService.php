<?php

namespace App\Modules\Branches\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Entitlements\EntitlementService;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\Models\Membership;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Sucursales y puntos de venta. Los documentos históricos no se borran:
 * se archivan (estado archived) y dejan de estar disponibles para operar.
 */
class BranchService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Branch
    {
        return DB::transaction(function () use ($data): Branch {
            $this->entitlements->assertCanAdd('branches.max', Branch::query()->where('status', Branch::ACTIVE)->lockForUpdate()->count());
            $this->assertManager($data['manager_membership_id'] ?? null);

            $branch = new Branch;
            $branch->fill($data)->forceFill(['status' => Branch::ACTIVE]);
            $this->saveUnique($branch, 'Ya existe una sucursal con ese código.');
            $this->audit->record('branch.created', $branch, null, $branch->only($branch->getFillable()));

            return $branch;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Branch $branch, array $data): Branch
    {
        $this->entitlements->assertOperative();
        $this->assertManager($data['manager_membership_id'] ?? null);

        return DB::transaction(function () use ($branch, $data): Branch {
            $original = $branch->getAttributes();
            $branch->fill($data);
            $this->saveUnique($branch, 'Ya existe una sucursal con ese código.');
            $this->audit->recordChanges('branch.updated', $branch, $original);

            return $branch;
        });
    }

    public function archive(Branch $branch, string $reason): void
    {
        $this->entitlements->assertOperative();

        if (! $branch->isActive()) {
            throw new UserFacingException('La sucursal ya está archivada.');
        }

        DB::transaction(function () use ($branch, $reason): void {
            $active = Branch::query()->where('status', Branch::ACTIVE)->lockForUpdate()->count();

            if ($active <= 1) {
                throw new UserFacingException('La empresa necesita al menos una sucursal activa.');
            }

            if (DB::table('stock_balances')->where('company_id', $branch->company_id)->where('branch_id', $branch->id)->where('quantity', '>', 0)->exists()) {
                throw new UserFacingException('La sucursal tiene existencias. Transfiérelas o ajústalas antes de archivarla.');
            }

            if (DB::table('cash_sessions')->where('company_id', $branch->company_id)->where('branch_id', $branch->id)->where('status', 'open')->exists()) {
                throw new UserFacingException('La sucursal tiene una caja abierta. Ciérrala antes de archivarla.');
            }

            if (DB::table('transfers')->where('company_id', $branch->company_id)->where('to_branch_id', $branch->id)->where('status', 'dispatched')->exists()) {
                throw new UserFacingException('Hay transferencias en camino a esta sucursal. Recíbelas antes de archivarla.');
            }

            $branch->forceFill(['status' => Branch::ARCHIVED])->save();
            PointOfSale::query()->where('branch_id', $branch->id)->update(['status' => PointOfSale::ARCHIVED]);
            $this->audit->record('branch.archived', $branch, ['status' => Branch::ACTIVE], ['status' => Branch::ARCHIVED], $reason);
        });
    }

    public function restore(Branch $branch): void
    {
        if ($branch->isActive()) {
            return;
        }

        DB::transaction(function () use ($branch): void {
            $this->entitlements->assertCanAdd('branches.max', Branch::query()->where('status', Branch::ACTIVE)->lockForUpdate()->count());
            $branch->forceFill(['status' => Branch::ACTIVE])->save();
            $this->audit->record('branch.restored', $branch, ['status' => Branch::ARCHIVED], ['status' => Branch::ACTIVE]);
        });
    }

    /** @param array{code: string, name: string} $data */
    public function createPointOfSale(Branch $branch, array $data): PointOfSale
    {
        if (! $branch->isActive()) {
            throw new UserFacingException('No se pueden agregar puntos de venta a una sucursal archivada.');
        }

        return DB::transaction(function () use ($branch, $data): PointOfSale {
            $this->entitlements->assertCanAdd('points_of_sale.max', PointOfSale::query()->where('status', PointOfSale::ACTIVE)->lockForUpdate()->count());

            $pos = new PointOfSale;
            $pos->fill($data)->forceFill(['branch_id' => $branch->id, 'status' => PointOfSale::ACTIVE]);
            $this->saveUnique($pos, 'Ya existe un punto de venta con ese código en la sucursal.');
            $this->audit->record('pos.created', $pos, null, ['branch_id' => $branch->id] + $data);

            return $pos;
        });
    }

    /** @param array{code: string, name: string} $data */
    public function updatePointOfSale(PointOfSale $pos, array $data): PointOfSale
    {
        $this->entitlements->assertOperative();

        return DB::transaction(function () use ($pos, $data): PointOfSale {
            $original = $pos->getAttributes();
            $pos->fill($data);
            $this->saveUnique($pos, 'Ya existe un punto de venta con ese código en la sucursal.');
            $this->audit->recordChanges('pos.updated', $pos, $original);

            return $pos;
        });
    }

    public function archivePointOfSale(PointOfSale $pos, string $reason): void
    {
        $this->entitlements->assertOperative();

        if ($pos->status !== PointOfSale::ACTIVE) {
            throw new UserFacingException('El punto de venta ya está archivado.');
        }

        DB::transaction(function () use ($pos, $reason): void {
            $pos->forceFill(['status' => PointOfSale::ARCHIVED])->save();
            $this->audit->record('pos.archived', $pos, ['status' => PointOfSale::ACTIVE], ['status' => PointOfSale::ARCHIVED], $reason);
        });
    }

    private function assertManager(mixed $membershipId): void
    {
        if ($membershipId !== null && ! Membership::query()->whereKey($membershipId)->where('status', Membership::STATUS_ACTIVE)->exists()) {
            throw new UserFacingException('El responsable seleccionado no es un usuario activo de la empresa.');
        }
    }

    private function saveUnique(Branch|PointOfSale $model, string $message): void
    {
        try {
            $model->save();
        } catch (UniqueConstraintViolationException) {
            throw new UserFacingException($message);
        }
    }
}
