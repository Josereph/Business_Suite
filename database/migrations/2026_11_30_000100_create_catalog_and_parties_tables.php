<?php

use App\Core\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrega C — catálogo (unidades, categorías, marcas, impuestos, productos,
 * presentaciones, historial de precios) y terceros (clientes, notas, proveedores).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('code', 10);
            $table->string('name', 60);
            $table->boolean('allows_decimals')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 120);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'name']);
            TenantSchema::foreign($table, 'parent_id', 'categories');
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('name', 120);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('code', 20);
            $table->string('name', 80);
            $table->decimal('rate', 7, 4); // fracción: 0.1300 = 13 %
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('tax_rate_history', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('tax_id');
            $table->decimal('old_rate', 7, 4)->nullable();
            $table->decimal('new_rate', 7, 4);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'tax_id', 'taxes');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('type', 10)->default('product'); // product | service
            $table->string('sku', 40);
            $table->string('barcode', 60)->nullable();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('unit_id');
            $table->unsignedBigInteger('tax_id')->nullable();
            $table->string('tax_treatment', 12)->default('taxed'); // taxed | exempt | nonsubject
            $table->decimal('price', 19, 4)->default(0);
            $table->decimal('reference_cost', 19, 6)->default(0); // último costo de compra (referencia)
            $table->boolean('track_stock')->default(true);
            $table->decimal('min_stock', 18, 4)->nullable();
            $table->decimal('max_stock', 18, 4)->nullable();
            $table->boolean('allow_discount')->default(true);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'sku']);
            $table->unique(['company_id', 'barcode']);
            $table->index(['company_id', 'status', 'name']);
            TenantSchema::foreign($table, 'category_id', 'categories');
            TenantSchema::foreign($table, 'brand_id', 'brands');
            TenantSchema::foreign($table, 'unit_id', 'units');
            TenantSchema::foreign($table, 'tax_id', 'taxes');
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_check CHECK (price >= 0)');

        Schema::create('presentations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('product_id');
            $table->string('name', 80);
            $table->decimal('factor', 18, 4); // unidades base que contiene
            $table->string('barcode', 60)->nullable();
            $table->decimal('price', 19, 4);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'barcode']);
            TenantSchema::foreign($table, 'product_id', 'products', 'cascade');
        });
        DB::statement('ALTER TABLE presentations ADD CONSTRAINT presentations_factor_check CHECK (factor > 0 AND price >= 0)');

        Schema::create('price_history', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('presentation_id')->nullable();
            $table->decimal('old_price', 19, 4)->nullable();
            $table->decimal('new_price', 19, 4);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'product_id', 'products');
            TenantSchema::foreign($table, 'presentation_id', 'presentations');
            $table->index(['company_id', 'product_id', 'created_at']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('kind', 10)->default('person'); // person | company
            $table->string('name', 200);
            $table->string('trade_name', 200)->nullable();
            $table->string('document_type', 12)->nullable(); // DUI | NIT | PASAPORTE | OTRO
            $table->string('document_number', 30)->nullable();
            $table->string('nit', 20)->nullable();
            $table->string('nrc', 20)->nullable();
            $table->string('economic_activity', 200)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('department_code', 4)->nullable();
            $table->string('municipality_code', 6)->nullable();
            $table->string('district_code', 8)->nullable();
            $table->boolean('credit_enabled')->default(false);
            $table->decimal('credit_limit', 19, 2)->default(0);
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->string('segment', 40)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'document_type', 'document_number']);
            $table->index(['company_id', 'status', 'name']);
            $table->index(['company_id', 'segment']);
        });
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_credit_check CHECK (credit_limit >= 0)');

        Schema::create('customer_notes', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('customer_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'customer_id', 'customers', 'cascade');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('name', 200);
            $table->string('trade_name', 200)->nullable();
            $table->string('nit', 20)->nullable();
            $table->string('nrc', 20)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('department_code', 4)->nullable();
            $table->string('municipality_code', 6)->nullable();
            $table->string('district_code', 8)->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'nit']);
            $table->index(['company_id', 'status', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['suppliers', 'customer_notes', 'customers', 'price_history', 'presentations', 'products', 'tax_rate_history', 'taxes', 'brands', 'categories', 'units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
