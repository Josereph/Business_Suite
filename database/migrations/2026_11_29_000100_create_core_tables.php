<?php

use App\Core\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entrega B — núcleo: plataforma (planes y características), empresas,
 * suscripción, permisos, roles, membresías, sucursales, puntos de venta,
 * invitaciones, auditoría y eventos de autenticación.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------- Plataforma (sin company_id)
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 80);
            $table->text('description')->nullable();
            $table->decimal('monthly_price', 19, 2)->nullable();
            $table->boolean('is_public')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 120);
            $table->string('type', 10); // boolean | limit
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('features')->restrictOnDelete();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('limit_value')->nullable(); // null = sin límite
            $table->timestamps();
            $table->unique(['plan_id', 'feature_id']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('module', 40)->index();
            $table->string('description', 191);
            $table->timestamps();
        });

        // ---------------------------------------------------------- Empresa
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('trade_name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('nit', 20)->nullable();
            $table->string('nrc', 20)->nullable();
            $table->string('economic_activity_code', 10)->nullable();
            $table->string('economic_activity', 200)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('department_code', 4)->nullable();
            $table->string('municipality_code', 6)->nullable();
            $table->string('district_code', 8)->nullable();
            $table->char('country_code', 2)->default('SV');
            $table->char('currency', 3)->default('USD');
            $table->string('timezone', 64)->default('America/El_Salvador');
            $table->string('date_format', 20)->default('d/m/Y');
            $table->string('locale', 10)->default('es_SV');
            $table->boolean('prices_include_tax')->default(true);
            $table->string('logo_path', 255)->nullable();
            $table->string('status', 20)->default('active'); // active | suspended
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('status', 20); // trialing | active | past_due | suspended | cancelled
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('subscription_status_history', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('subscription_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 255)->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            TenantSchema::foreign($table, 'subscription_id', 'subscriptions');
        });

        Schema::create('company_feature_overrides', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->foreignId('feature_id')->constrained('features')->restrictOnDelete();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('limit_value')->nullable();
            $table->string('reason', 255);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('granted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'feature_id']);
        });

        // ---------------------------------------------------------- Acceso
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table);
            $table->string('template_code', 40)->nullable(); // rol inicial del que proviene
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->boolean('is_owner')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('role_id');
            $table->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            TenantSchema::foreign($table, 'role_id', 'roles', 'cascade');
            $table->unique(['role_id', 'permission_id']);
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('active'); // active | suspended
            $table->boolean('all_branches')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('membership_roles', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('created_at')->useCurrent();
            TenantSchema::foreign($table, 'membership_id', 'memberships', 'cascade');
            TenantSchema::foreign($table, 'role_id', 'roles');
            $table->unique(['membership_id', 'role_id']);
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('code', 4); // código de establecimiento (DTE)
            $table->string('name', 120);
            $table->string('address_line', 255)->nullable();
            $table->string('department_code', 4)->nullable();
            $table->string('municipality_code', 6)->nullable();
            $table->string('district_code', 8)->nullable();
            $table->string('phone', 30)->nullable();
            $table->unsignedBigInteger('manager_membership_id')->nullable();
            $table->string('status', 20)->default('active'); // active | archived
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'status']);
            TenantSchema::foreign($table, 'manager_membership_id', 'memberships');
        });

        Schema::create('membership_branches', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('branch_id');
            $table->timestamp('created_at')->useCurrent();
            TenantSchema::foreign($table, 'membership_id', 'memberships', 'cascade');
            TenantSchema::foreign($table, 'branch_id', 'branches');
            $table->unique(['membership_id', 'branch_id']);
        });

        Schema::create('points_of_sale', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->unsignedBigInteger('branch_id');
            $table->string('code', 4); // código de punto de venta (DTE)
            $table->string('name', 80);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            TenantSchema::foreign($table, 'branch_id', 'branches');
            $table->unique(['company_id', 'branch_id', 'code']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantSchema::company($table);
            $table->string('email', 191);
            $table->unsignedBigInteger('role_id');
            $table->boolean('all_branches')->default(false);
            $table->json('branch_ids')->nullable();
            $table->char('token_hash', 64)->unique(); // SHA-256 del token; el token solo viaja por correo
            $table->foreignId('invited_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            TenantSchema::foreign($table, 'role_id', 'roles');
            $table->index(['company_id', 'email']);
        });

        // ---------------------------------------------------------- Trazabilidad
        // Solo inserción y lectura para el usuario de la aplicación (ADR 0004, `php artisan db:grant-app`).
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            TenantSchema::company($table, referenceable: false);
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            TenantSchema::foreign($table, 'branch_id', 'branches');
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
            $table->index(['company_id', 'action']);
        });

        Schema::create('platform_audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('action', 80);
            $table->json('data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->index('created_at');
        });

        Schema::create('auth_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event', 40);
            $table->string('email', 191)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index(['email', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach ([
            'auth_events', 'platform_audit_log', 'audit_log', 'invitations', 'points_of_sale',
            'membership_branches', 'branches', 'membership_roles', 'memberships', 'role_permissions',
            'roles', 'company_feature_overrides', 'subscription_status_history', 'subscriptions',
            'companies', 'permissions', 'plan_features', 'features', 'plans',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
