<?php

namespace App\Modules\Parties\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\UserFacingException;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerNote;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Clientes y proveedores. El crédito de un cliente (habilitado, límite y
 * plazo) solo se cambia con el permiso customers.credit.
 */
class PartyService
{
    public const CUSTOMER_FIELDS = [
        'kind', 'name', 'trade_name', 'document_type', 'document_number', 'nit', 'nrc', 'economic_activity',
        'email', 'phone', 'address_line', 'department_code', 'municipality_code', 'district_code', 'segment', 'notes',
    ];

    public const CREDIT_FIELDS = ['credit_enabled', 'credit_limit', 'credit_days'];

    public const SUPPLIER_FIELDS = [
        'name', 'trade_name', 'nit', 'nrc', 'contact_name', 'email', 'phone', 'address_line',
        'department_code', 'municipality_code', 'district_code', 'payment_terms_days', 'notes',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveCustomer(array $data, ?Customer $customer, bool $canManageCredit): Customer
    {
        $this->entitlements->assertOperative();
        $isNew = $customer === null;
        $customer ??= new Customer;

        $attributes = array_intersect_key($data, array_flip(self::CUSTOMER_FIELDS));
        $attributes['document_number'] = ($attributes['document_number'] ?? null) ?: null;
        $attributes['document_type'] = $attributes['document_number'] !== null ? ($attributes['document_type'] ?? 'OTRO') : null;

        $creditChanges = array_intersect_key($data, array_flip(self::CREDIT_FIELDS));

        if ($creditChanges !== []) {
            $creditChanges['credit_enabled'] = (bool) ($creditChanges['credit_enabled'] ?? false);
            $creditChanges['credit_limit'] = Dec::money((string) ($creditChanges['credit_limit'] ?? '0'));
            $creditChanges['credit_days'] = (int) ($creditChanges['credit_days'] ?? 0);

            $changed = $isNew
                ? $creditChanges['credit_enabled'] || ! Dec::isZero($creditChanges['credit_limit'])
                : $creditChanges['credit_enabled'] !== $customer->credit_enabled
                    || Dec::cmp($creditChanges['credit_limit'], (string) $customer->credit_limit) !== 0
                    || $creditChanges['credit_days'] !== (int) $customer->credit_days;

            if ($changed && ! $canManageCredit) {
                throw new UserFacingException('No tienes permiso para asignar o cambiar el crédito de clientes.', 403);
            }

            if (Dec::of($creditChanges['credit_limit'])->isNegative()) {
                throw new UserFacingException('El límite de crédito no puede ser negativo.');
            }

            $attributes += $creditChanges;
        }

        return DB::transaction(function () use ($customer, $attributes, $isNew): Customer {
            $original = $customer->getAttributes();
            $customer->forceFill($attributes + ($isNew ? ['status' => 'active'] : []));

            try {
                $customer->save();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingException('Ya existe un cliente con ese documento de identidad.');
            }

            $isNew ? $this->audit->record('customer.created', $customer, null, $attributes) : $this->audit->recordChanges('customer.updated', $customer, $original);

            return $customer;
        });
    }

    public function addNote(Customer $customer, string $body): CustomerNote
    {
        return DB::transaction(function () use ($customer, $body): CustomerNote {
            $note = new CustomerNote;
            $note->forceFill(['customer_id' => $customer->id, 'user_id' => Auth::id(), 'body' => $body])->save();
            $this->audit->record('customer.note_added', $customer, null, ['note_id' => $note->id]);

            return $note;
        });
    }

    /** @param array<string, mixed> $data */
    public function saveSupplier(array $data, ?Supplier $supplier = null): Supplier
    {
        $this->entitlements->assertOperative();
        $isNew = $supplier === null;
        $supplier ??= new Supplier;
        $attributes = array_intersect_key($data, array_flip(self::SUPPLIER_FIELDS));
        $attributes['nit'] = ($attributes['nit'] ?? null) ?: null;
        $attributes['payment_terms_days'] = (int) ($attributes['payment_terms_days'] ?? 0);

        return DB::transaction(function () use ($supplier, $attributes, $isNew): Supplier {
            $original = $supplier->getAttributes();
            $supplier->forceFill($attributes + ($isNew ? ['status' => 'active'] : []));

            try {
                $supplier->save();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingException('Ya existe un proveedor con ese NIT.');
            }

            $isNew ? $this->audit->record('supplier.created', $supplier, null, $attributes) : $this->audit->recordChanges('supplier.updated', $supplier, $original);

            return $supplier;
        });
    }

    public function setStatus(Customer|Supplier $party, string $status): void
    {
        $type = $party instanceof Customer ? 'customer' : 'supplier';

        DB::transaction(function () use ($party, $status, $type): void {
            $before = $party->status;
            $party->forceFill(['status' => $status])->save();
            $this->audit->record("{$type}.".($status === 'archived' ? 'archived' : 'restored'), $party, ['status' => $before], ['status' => $status]);
        });
    }

    /** Saldo pendiente total de un cliente (cuentas por cobrar abiertas). */
    public function customerBalance(Customer $customer): string
    {
        return Dec::money(DB::table('receivables')->where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)->where('status', 'open')->sum('balance'));
    }
}
