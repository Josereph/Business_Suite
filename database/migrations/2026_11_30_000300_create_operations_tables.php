<?php

use App\Core\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrega E — operaciones: métodos de pago, sesiones de caja, libro de
 * movimientos de dinero (solo inserción), ventas, ventas en espera,
 * cotizaciones, cuentas por cobrar y cobros, compras, órdenes, cuentas por
 * pagar y pagos, devoluciones de clientes y a proveedores, y gastos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('code', 20);
            $table->string('name', 60);
            $table->string('kind', 12); // cash | card | transfer | other
            $table->boolean('requires_reference')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('point_of_sale_id');
            $table->unsignedBigInteger('number');
            $table->string('status', 10); // open | closed
            // 1 mientras está abierta, NULL al cerrar: UNIQUE garantiza una sola sesión abierta por caja.
            $table->unsignedTinyInteger('open_marker')->nullable();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->decimal('opening_amount', 19, 2);
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('expected_cash', 19, 2)->nullable();
            $table->decimal('counted_cash', 19, 2)->nullable();
            $table->decimal('difference', 19, 2)->nullable();
            $table->string('closing_notes', 500)->nullable();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'point_of_sale_id', 'open_marker']);
            $table->unique(['company_id', 'branch_id', 'number']);
            $table->index(['company_id', 'status']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'point_of_sale_id', 'points_of_sale');
        });
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_opening_check CHECK (opening_amount >= 0)');

        Schema::create('customer_payments', function (Blueprint $table) { // se crea antes para las FK de movimientos
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('amount', 19, 2);
            $table->decimal('unapplied_amount', 19, 2)->default(0); // anticipo / saldo a favor
            $table->string('reference', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->char('idempotency_key', 36)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'customer_id', 'customers');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
        });
        DB::statement('ALTER TABLE customer_payments ADD CONSTRAINT customer_payments_amount_check CHECK (amount > 0 AND unapplied_amount >= 0 AND unapplied_amount <= amount)');

        // Libro único de dinero (Fase 0 §4). Solo inserción.
        Schema::create('financial_movements', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->unsignedBigInteger('payment_method_id');
            $table->string('direction', 3); // in | out
            $table->string('kind', 30);
            $table->decimal('amount', 19, 2);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->unsignedSmallInteger('seq')->default(1);
            $table->string('description', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamp('created_at', 6)->useCurrent();
            // Un movimiento por origen, cuenta, sentido y renglón: el mismo cobro no se registra dos veces.
            $table->unique(['company_id', 'source_type', 'source_id', 'payment_method_id', 'direction', 'seq'], 'financial_movements_origin_unique');
            $table->index(['company_id', 'cash_session_id']);
            $table->index(['company_id', 'business_date']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
        });
        DB::statement("ALTER TABLE financial_movements ADD CONSTRAINT financial_movements_check CHECK (amount > 0 AND direction IN ('in','out'))");

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('point_of_sale_id');
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->string('status', 12); // completed | voided
            $table->unsignedBigInteger('customer_id')->nullable();
            // Fotografía del cliente al momento de la venta.
            $table->string('customer_name', 200)->nullable();
            $table->string('customer_document', 40)->nullable();
            $table->string('customer_nit', 20)->nullable();
            $table->string('customer_nrc', 20)->nullable();
            $table->boolean('prices_include_tax');
            $table->decimal('subtotal', 19, 2);
            $table->decimal('discount_total', 19, 2);
            $table->decimal('tax_total', 19, 2);
            $table->decimal('total', 19, 2);
            $table->decimal('paid_total', 19, 2);
            $table->decimal('change_amount', 19, 2);
            $table->decimal('credit_amount', 19, 2);
            $table->decimal('cost_total', 19, 4);
            $table->char('idempotency_key', 36)->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->unsignedBigInteger('quote_id')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique(['company_id', 'branch_id', 'number']);
            $table->index(['company_id', 'business_date', 'status']);
            $table->index(['company_id', 'customer_id']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'point_of_sale_id', 'points_of_sale');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
            TenantSchema::foreign($table, 'customer_id', 'customers');
        });
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_totals_check CHECK (total >= 0 AND paid_total >= 0 AND change_amount >= 0 AND credit_amount >= 0)');

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->unsignedBigInteger('sale_id');
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('presentation_id')->nullable();
            $table->string('sku', 40);
            $table->string('name', 200);
            $table->string('unit_name', 80);
            $table->decimal('quantity', 18, 4); // en la presentación vendida
            $table->decimal('base_quantity', 18, 4); // en unidades base (inventario)
            $table->decimal('unit_price', 19, 4);
            $table->decimal('discount', 19, 2);
            $table->unsignedBigInteger('tax_id')->nullable();
            $table->decimal('tax_rate', 7, 4);
            $table->string('tax_treatment', 12);
            $table->decimal('base', 19, 2);
            $table->decimal('tax', 19, 2);
            $table->decimal('total', 19, 2);
            $table->decimal('unit_cost', 19, 6); // costo promedio vigente al vender (por unidad base)
            $table->decimal('cost_total', 19, 4);
            $table->decimal('returned_quantity', 18, 4)->default(0); // unidades base devueltas
            TenantSchema::foreign($table, 'sale_id', 'sales', 'cascade');
            TenantSchema::foreign($table, 'product_id', 'products');
            TenantSchema::foreign($table, 'presentation_id', 'presentations');
            TenantSchema::foreign($table, 'tax_id', 'taxes');
            $table->unique(['sale_id', 'line_no']);
        });
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_return_check CHECK (returned_quantity >= 0 AND returned_quantity <= base_quantity)');

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('amount', 19, 2);
            $table->string('reference', 60)->nullable();
            TenantSchema::foreign($table, 'sale_id', 'sales', 'cascade');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
        });

        Schema::create('held_sales', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('label', 80);
            $table->json('payload');
            $table->timestamps();
            TenantSchema::foreign($table, 'branch_id', 'branches');
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('number');
            $table->string('status', 12); // open | converted | cancelled
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name', 200)->nullable();
            $table->date('valid_until');
            $table->boolean('prices_include_tax');
            $table->decimal('subtotal', 19, 2);
            $table->decimal('discount_total', 19, 2);
            $table->decimal('tax_total', 19, 2);
            $table->decimal('total', 19, 2);
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'customer_id', 'customers');
            TenantSchema::foreign($table, 'sale_id', 'sales');
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('quote_id');
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('product_id');
            $table->string('name', 200);
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 19, 4);
            $table->decimal('discount', 19, 2);
            $table->decimal('tax_rate', 7, 4);
            $table->string('tax_treatment', 12);
            $table->decimal('base', 19, 2);
            $table->decimal('tax', 19, 2);
            $table->decimal('total', 19, 2);
            TenantSchema::foreign($table, 'quote_id', 'quotes', 'cascade');
            TenantSchema::foreign($table, 'product_id', 'products');
        });

        Schema::create('receivables', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->decimal('original_amount', 19, 2);
            $table->decimal('balance', 19, 2);
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('status', 12); // open | paid | cancelled
            $table->timestamps();
            $table->index(['company_id', 'customer_id', 'status']);
            $table->index(['company_id', 'status', 'due_date']);
            TenantSchema::foreign($table, 'customer_id', 'customers');
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'sale_id', 'sales');
        });
        // Saldo siempre entre cero y el monto original (Fase 0 §4).
        DB::statement('ALTER TABLE receivables ADD CONSTRAINT receivables_balance_check CHECK (balance >= 0 AND balance <= original_amount AND original_amount > 0)');

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('customer_payment_id');
            $table->unsignedBigInteger('receivable_id');
            $table->decimal('amount', 19, 2);
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'customer_payment_id', 'customer_payments');
            TenantSchema::foreign($table, 'receivable_id', 'receivables');
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('number');
            $table->string('status', 20); // open | partial | received | cancelled
            $table->date('expected_date')->nullable();
            $table->string('notes', 500)->nullable();
            $table->decimal('total', 19, 2);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'supplier_id', 'suppliers');
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('received_quantity', 18, 4)->default(0);
            $table->decimal('unit_cost', 19, 4);
            TenantSchema::foreign($table, 'purchase_order_id', 'purchase_orders', 'cascade');
            TenantSchema::foreign($table, 'product_id', 'products');
        });
        DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT po_lines_check CHECK (quantity > 0 AND received_quantity >= 0 AND received_quantity <= quantity)');

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->string('supplier_document', 40)->nullable();
            $table->date('supplier_document_date')->nullable();
            $table->string('condition', 10); // cash | credit
            $table->date('due_date')->nullable();
            $table->string('status', 12); // confirmed | voided
            $table->decimal('subtotal', 19, 2);
            $table->decimal('tax_total', 19, 2);
            $table->decimal('extra_costs', 19, 2); // flete y otros gastos prorrateados al costo
            $table->decimal('total', 19, 2);
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->char('idempotency_key', 36)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique(['company_id', 'branch_id', 'number']);
            $table->unique(['company_id', 'supplier_id', 'supplier_document']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'supplier_id', 'suppliers');
            TenantSchema::foreign($table, 'purchase_order_id', 'purchase_orders');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('purchase_order_line_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_cost', 19, 4); // costo del proveedor, sin impuesto
            $table->decimal('landed_unit_cost', 19, 6); // con gastos prorrateados: entra al inventario
            $table->decimal('tax_rate', 7, 4);
            $table->decimal('base', 19, 2);
            $table->decimal('tax', 19, 2);
            $table->decimal('total', 19, 2);
            $table->decimal('returned_quantity', 18, 4)->default(0);
            TenantSchema::foreign($table, 'purchase_id', 'purchases', 'cascade');
            TenantSchema::foreign($table, 'purchase_order_line_id', 'purchase_order_lines');
            TenantSchema::foreign($table, 'product_id', 'products');
        });
        DB::statement('ALTER TABLE purchase_lines ADD CONSTRAINT purchase_lines_check CHECK (quantity > 0 AND returned_quantity >= 0 AND returned_quantity <= quantity)');

        Schema::create('payables', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->decimal('original_amount', 19, 2);
            $table->decimal('balance', 19, 2);
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('status', 12); // open | paid | cancelled
            $table->timestamps();
            $table->index(['company_id', 'supplier_id', 'status']);
            TenantSchema::foreign($table, 'supplier_id', 'suppliers');
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'purchase_id', 'purchases');
        });
        DB::statement('ALTER TABLE payables ADD CONSTRAINT payables_balance_check CHECK (balance >= 0 AND balance <= original_amount AND original_amount > 0)');

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('amount', 19, 2);
            $table->string('reference', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->char('idempotency_key', 36)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'supplier_id', 'suppliers');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('supplier_payment_id');
            $table->unsignedBigInteger('payable_id');
            $table->decimal('amount', 19, 2);
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'supplier_payment_id', 'supplier_payments');
            TenantSchema::foreign($table, 'payable_id', 'payables');
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('number');
            $table->string('reason', 500);
            $table->string('refund_type', 12); // cash | credit (abono a su cuenta)
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->decimal('total', 19, 2);
            $table->decimal('refunded_amount', 19, 2);
            $table->decimal('credited_amount', 19, 2);
            $table->char('idempotency_key', 36)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'sale_id', 'sales');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4); // unidades base
            $table->string('condition', 10); // good | damaged
            $table->decimal('base', 19, 2);
            $table->decimal('tax', 19, 2);
            $table->decimal('total', 19, 2);
            $table->decimal('unit_cost', 19, 6);
            TenantSchema::foreign($table, 'sale_return_id', 'sale_returns', 'cascade');
            TenantSchema::foreign($table, 'sale_item_id', 'sale_items');
            TenantSchema::foreign($table, 'product_id', 'products');
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('number');
            $table->string('reason', 500);
            $table->decimal('total', 19, 2);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'purchase_id', 'purchases');
        });

        Schema::create('supplier_return_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('supplier_return_id');
            $table->unsignedBigInteger('purchase_line_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_cost', 19, 6);
            $table->decimal('total', 19, 2);
            TenantSchema::foreign($table, 'supplier_return_id', 'supplier_returns', 'cascade');
            TenantSchema::foreign($table, 'purchase_line_id', 'purchase_lines');
            TenantSchema::foreign($table, 'product_id', 'products');
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('name', 80);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('expense_category_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->string('description', 255);
            $table->string('document_number', 40)->nullable();
            $table->decimal('amount', 19, 2);
            $table->unsignedBigInteger('payment_method_id');
            $table->unsignedBigInteger('cash_session_id')->nullable();
            $table->string('status', 12); // confirmed | voided
            $table->string('void_reason', 500)->nullable();
            $table->char('idempotency_key', 36)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique(['company_id', 'branch_id', 'number']);
            $table->index(['company_id', 'business_date']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'expense_category_id', 'expense_categories');
            TenantSchema::foreign($table, 'supplier_id', 'suppliers');
            TenantSchema::foreign($table, 'payment_method_id', 'payment_methods');
            TenantSchema::foreign($table, 'cash_session_id', 'cash_sessions');
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_check CHECK (amount > 0)');

        Schema::table('sales', function (Blueprint $table) {
            TenantSchema::foreign($table, 'quote_id', 'quotes');
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropForeign(TenantSchema::foreignName('sales', 'quote_id')));

        foreach ([
            'expenses', 'expense_categories', 'supplier_return_lines', 'supplier_returns', 'sale_return_items', 'sale_returns',
            'supplier_payment_allocations', 'supplier_payments', 'payables', 'purchase_lines', 'purchases',
            'purchase_order_lines', 'purchase_orders', 'payment_allocations', 'receivables', 'quote_items', 'quotes',
            'held_sales', 'sale_payments', 'sale_items', 'sales', 'financial_movements', 'customer_payments',
            'cash_sessions', 'payment_methods',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
