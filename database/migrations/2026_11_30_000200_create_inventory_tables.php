<?php

use App\Core\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrega D — inventario: saldos (derivados y bloqueables), kardex
 * (solo inserción), ajustes, transferencias, conteos físicos y numeración.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Numeración por empresa, sucursal y tipo de documento, asignada con bloqueo.
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('branch_id');
            $table->string('doc_type', 30);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'doc_type']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('avg_cost', 19, 6)->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'product_id']);
            $table->index(['company_id', 'product_id']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'product_id', 'products');
        });
        // Existencia negativa no permitida en la primera versión (Fase 0 §2).
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_qty_check CHECK (quantity >= 0 AND avg_cost >= 0)');

        // Kardex: inmutable. source_type/source_id identifican el documento de origen
        // (referencia polimórfica tipada por constantes de StockMovement).
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('product_id');
            $table->string('type', 30);
            $table->decimal('quantity', 18, 4); // positiva = entrada, negativa = salida
            $table->decimal('unit_cost', 19, 6);
            $table->decimal('total_cost', 19, 4);
            $table->decimal('qty_before', 18, 4);
            $table->decimal('qty_after', 18, 4);
            $table->decimal('avg_cost_before', 19, 6);
            $table->decimal('avg_cost_after', 19, 6);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'product_id', 'products');
            $table->index(['company_id', 'product_id', 'branch_id', 'id']);
            $table->index(['company_id', 'business_date']);
            $table->index(['company_id', 'source_type', 'source_id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('number');
            $table->string('kind', 20); // entry | exit | waste | count
            $table->string('reason', 255);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('stock_adjustment_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4); // con signo: + entra, − sale
            $table->decimal('unit_cost', 19, 6);
            TenantSchema::foreign($table, 'stock_adjustment_id', 'stock_adjustments', 'cascade');
            TenantSchema::foreign($table, 'product_id', 'products');
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('from_branch_id');
            $table->unsignedBigInteger('to_branch_id');
            $table->string('status', 20); // dispatched | received | cancelled
            $table->text('notes')->nullable();
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('dispatched_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'from_branch_id', 'number']);
            $table->index(['company_id', 'status']);
            TenantSchema::foreign($table, 'from_branch_id', 'branches');
            TenantSchema::foreign($table, 'to_branch_id', 'branches');
        });
        DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_branches_check CHECK (from_branch_id <> to_branch_id)');

        Schema::create('transfer_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('received_quantity', 18, 4)->nullable();
            $table->decimal('unit_cost', 19, 6);
            TenantSchema::foreign($table, 'transfer_id', 'transfers', 'cascade');
            TenantSchema::foreign($table, 'product_id', 'products');
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('number');
            $table->string('status', 20); // open | approved | cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('stock_adjustment_id')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'number']);
            TenantSchema::foreign($table, 'branch_id', 'branches');
            TenantSchema::foreign($table, 'stock_adjustment_id', 'stock_adjustments');
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('stock_count_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('counted_quantity', 18, 4)->nullable();
            $table->decimal('system_quantity', 18, 4)->nullable(); // fijada al aprobar
            $table->decimal('difference', 18, 4)->nullable();
            TenantSchema::foreign($table, 'stock_count_id', 'stock_counts', 'cascade');
            TenantSchema::foreign($table, 'product_id', 'products');
            $table->unique(['stock_count_id', 'product_id']);
        });
    }

    public function down(): void
    {
        foreach (['stock_count_lines', 'stock_counts', 'transfer_lines', 'transfers', 'stock_adjustment_lines', 'stock_adjustments', 'stock_movements', 'stock_balances', 'document_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
