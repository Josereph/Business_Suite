<?php

namespace App\Console\Commands;

use App\Core\Tenancy\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Conciliación de SOLO LECTURA (prompt Fase 3 §7.1). Informa diferencias y
 * nunca las corrige. Termina con código 1 si encuentra alguna.
 */
class ReconcileCommand extends Command
{
    protected $signature = 'business:reconcile {--company= : ULID de una empresa (por defecto, todas)}';

    protected $description = 'Comprueba los invariantes de inventario, dinero y saldos sin modificar nada';

    /** Cada consulta recibe la empresa y devuelve SOLO filas con diferencias. */
    private const CHECKS = [
        'Existencia distinta de la suma del kardex' => 'SELECT b.id FROM stock_balances b WHERE b.company_id = ? AND b.quantity <> (SELECT COALESCE(SUM(m.quantity),0) FROM stock_movements m WHERE m.company_id = b.company_id AND m.branch_id = b.branch_id AND m.product_id = b.product_id)',
        'Existencia negativa' => 'SELECT id FROM stock_balances WHERE company_id = ? AND quantity < 0',
        'Kardex con saldos que no encadenan' => 'SELECT id FROM stock_movements WHERE company_id = ? AND qty_before + quantity <> qty_after',
        'Costo promedio distinto del último movimiento' => 'SELECT b.id FROM stock_balances b JOIN stock_movements m ON m.id = (SELECT MAX(x.id) FROM stock_movements x WHERE x.company_id = b.company_id AND x.branch_id = b.branch_id AND x.product_id = b.product_id) WHERE b.company_id = ? AND b.avg_cost <> m.avg_cost_after',
        'Total de venta distinto de sus líneas' => 'SELECT s.id FROM sales s JOIN (SELECT sale_id, SUM(total) t, SUM(tax) x, SUM(base) b, SUM(discount) d FROM sale_items GROUP BY sale_id) i ON i.sale_id = s.id WHERE s.company_id = ? AND (s.total <> i.t OR s.tax_total <> i.x OR s.subtotal <> i.b OR s.discount_total <> i.d)',
        'Venta: pagado + crédito distinto del total' => 'SELECT id FROM sales WHERE company_id = ? AND paid_total + credit_amount <> total',
        'Venta: pagos registrados distintos de lo pagado' => "SELECT s.id FROM sales s WHERE s.company_id = ? AND s.paid_total <> (SELECT COALESCE(SUM(f.amount),0) FROM financial_movements f WHERE f.company_id = s.company_id AND f.source_type = 'sale' AND f.source_id = s.id AND f.direction = 'in')",
        'Venta anulada sin compensación de dinero' => "SELECT s.id FROM sales s WHERE s.company_id = ? AND s.status = 'voided' AND 0 <> (SELECT COALESCE(SUM(IF(f.direction = 'in', f.amount, -f.amount)),0) FROM financial_movements f WHERE f.company_id = s.company_id AND f.source_type = 'sale' AND f.source_id = s.id)",
        'Turno cerrado: efectivo esperado no cuadra' => "SELECT c.id FROM cash_sessions c WHERE c.company_id = ? AND c.status = 'closed' AND c.expected_cash <> c.opening_amount + (SELECT COALESCE(SUM(IF(f.direction = 'in', f.amount, -f.amount)),0) FROM financial_movements f JOIN payment_methods p ON p.id = f.payment_method_id AND p.kind = 'cash' WHERE f.company_id = c.company_id AND f.cash_session_id = c.id)",
        'Saldo por cobrar no explicado por cobros y devoluciones' => "SELECT r.id FROM receivables r WHERE r.company_id = ? AND r.status <> 'cancelled' AND r.balance <> r.original_amount - (SELECT COALESCE(SUM(a.amount),0) FROM payment_allocations a WHERE a.company_id = r.company_id AND a.receivable_id = r.id) - (SELECT COALESCE(SUM(d.credited_amount),0) FROM sale_returns d WHERE d.company_id = r.company_id AND d.sale_id = r.sale_id)",
        'Saldo por pagar mayor de lo explicado' => "SELECT p.id FROM payables p WHERE p.company_id = ? AND p.status <> 'cancelled' AND p.balance <> GREATEST(0, p.original_amount - (SELECT COALESCE(SUM(a.amount),0) FROM supplier_payment_allocations a WHERE a.company_id = p.company_id AND a.payable_id = p.id) - (SELECT COALESCE(SUM(d.total),0) FROM supplier_returns d WHERE d.company_id = p.company_id AND d.purchase_id = p.purchase_id))",
        'Cobro: aplicado + anticipo distinto del importe' => 'SELECT c.id FROM customer_payments c WHERE c.company_id = ? AND c.amount <> c.unapplied_amount + (SELECT COALESCE(SUM(a.amount),0) FROM payment_allocations a WHERE a.company_id = c.company_id AND a.customer_payment_id = c.id)',
        'Devuelto distinto de las devoluciones registradas' => 'SELECT i.id FROM sale_items i WHERE i.company_id = ? AND i.returned_quantity <> (SELECT COALESCE(SUM(r.quantity),0) FROM sale_return_items r WHERE r.company_id = i.company_id AND r.sale_item_id = i.id)',
        'Más recibido que despachado en una transferencia' => 'SELECT id FROM transfer_lines WHERE company_id = ? AND received_quantity > quantity',
    ];

    private const SOURCES = [
        'stock_movements' => ['sale' => 'sales', 'sale_return' => 'sale_returns', 'purchase' => 'purchases', 'supplier_return' => 'supplier_returns', 'stock_adjustment' => 'stock_adjustments', 'transfer' => 'transfers'],
        'financial_movements' => ['sale' => 'sales', 'sale_return' => 'sale_returns', 'purchase' => 'purchases', 'customer_payment' => 'customer_payments', 'supplier_payment' => 'supplier_payments', 'expense' => 'expenses', 'cash_session' => 'cash_sessions'],
    ];

    public function handle(): int
    {
        $companies = Company::query()->when($this->option('company'), fn ($q, $ulid) => $q->where('ulid', $ulid))->get();
        $problems = 0;

        foreach ($companies as $company) {
            foreach ($this->checks() as $label => $sql) {
                $ids = array_column(DB::select($sql, [$company->id]), 'id');

                if ($ids !== []) {
                    $problems += count($ids);
                    $this->error("{$company->trade_name}: {$label}: ".count($ids).' (id '.implode(', ', array_slice($ids, 0, 10)).')');
                }
            }
        }

        $this->info("Empresas revisadas: {$companies->count()}. Comprobaciones: ".count($this->checks()).". Diferencias: {$problems}.");

        return $problems === 0 && $companies->isNotEmpty() ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, string> */
    private function checks(): array
    {
        $checks = self::CHECKS;

        foreach (self::SOURCES as $ledger => $types) {
            $known = "'".implode("','", array_keys($types))."'";
            $checks["{$ledger}: tipo de origen desconocido"] = "SELECT id FROM {$ledger} WHERE company_id = ? AND source_type NOT IN ({$known})";

            foreach ($types as $type => $table) {
                $checks["{$ledger}: origen {$type} inexistente o de otra empresa"] = "SELECT m.id FROM {$ledger} m LEFT JOIN {$table} d ON d.id = m.source_id AND d.company_id = m.company_id WHERE m.company_id = ? AND m.source_type = '{$type}' AND d.id IS NULL";
            }
        }

        return $checks;
    }
}
