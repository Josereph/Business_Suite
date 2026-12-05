<?php

use App\Core\Audit\Http\Controllers\AuditLogController;
use App\Core\Auth\Http\Controllers\AccountController;
use App\Core\Auth\Http\Controllers\EmailVerificationController;
use App\Core\Auth\Http\Controllers\LoginController;
use App\Core\Auth\Http\Controllers\PasswordResetController;
use App\Core\Auth\Http\Controllers\RegisterController;
use App\Core\Tenancy\Http\Controllers\CompanySwitchController;
use App\Modules\Branches\Http\Controllers\BranchController;
use App\Modules\Branches\Http\Controllers\PointOfSaleController;
use App\Modules\Companies\Http\Controllers\CompanySettingsController;
use App\Modules\Companies\Http\Controllers\HomeController;
use App\Modules\Users\Http\Controllers\InvitationAcceptController;
use App\Modules\Users\Http\Controllers\InvitationController;
use App\Modules\Users\Http\Controllers\MemberController;
use App\Modules\Users\Http\Controllers\RoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas web
|--------------------------------------------------------------------------
| Públicas → invitados → autenticadas sin empresa → área de empresa (tenant).
| Toda ruta del área de empresa pasa por: auth, verified, tenant (contexto
| desde la sesión y una membresía activa), subscription (escrituras solo con
| suscripción operativa) y can:<permiso> (evaluado en el servidor).
*/

Route::view('/', 'public.home')->name('home');

// ------------------------------------------------------------------ Invitados
Route::middleware('guest')->group(function () {
    Route::get('/ingresar', [LoginController::class, 'create'])->name('login');
    Route::post('/ingresar', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::get('/registro', [RegisterController::class, 'create'])->name('register');
    Route::post('/registro', [RegisterController::class, 'store'])->middleware('throttle:register')->name('register.store');
    Route::get('/registro/enviado', [RegisterController::class, 'sent'])->name('register.sent');

    Route::get('/recuperar', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/recuperar', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/restablecer/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/restablecer', [PasswordResetController::class, 'update'])->middleware('throttle:password-reset')->name('password.update');
});

// Invitaciones: accesibles con o sin sesión.
Route::middleware('throttle:invitations')->group(function () {
    Route::get('/invitacion/{token}', [InvitationAcceptController::class, 'show'])->name('invitations.show');
    Route::post('/invitacion/{token}', [InvitationAcceptController::class, 'accept'])->name('invitations.accept');
});

// ------------------------------------------------------------------ Autenticado
Route::middleware('auth')->group(function () {
    Route::post('/salir', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/verificar-correo', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verificar-correo/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verificar-correo/reenviar', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:3,1')->name('verification.send');

    Route::middleware('verified')->group(function () {
        Route::get('/cuenta/seguridad', [AccountController::class, 'security'])->name('account.security');
        Route::put('/cuenta/contrasena', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('account.password');
        Route::delete('/cuenta/sesiones/{key}', [AccountController::class, 'destroySession'])->where('key', '[a-f0-9]{64}')->name('account.sessions.destroy');
        Route::post('/cuenta/sesiones/cerrar-otras', [AccountController::class, 'destroyOtherSessions'])->middleware('throttle:6,1')->name('account.sessions.others');

        Route::get('/empresas', [CompanySwitchController::class, 'select'])->name('companies.select');
        Route::post('/empresas/cambiar', [CompanySwitchController::class, 'switch'])->name('companies.switch');
    });
});

// ------------------------------------------------------------------ Área de empresa
Route::middleware(['auth', 'verified', 'tenant', 'subscription'])->prefix('app')->group(function () {
    Route::get('/', HomeController::class)->name('dashboard');
    Route::post('/sucursal', [BranchController::class, 'switch'])->name('branches.switch');

    Route::get('/empresa', [CompanySettingsController::class, 'edit'])->middleware('can:company.view')->name('company.edit');
    Route::put('/empresa', [CompanySettingsController::class, 'update'])->middleware('can:company.update')->name('company.update');

    Route::middleware('can:branches.view')->group(function () {
        Route::get('/sucursales', [BranchController::class, 'index'])->name('branches.index');
        Route::get('/sucursales/nueva', [BranchController::class, 'create'])->middleware('can:branches.manage')->name('branches.create');
        Route::post('/sucursales', [BranchController::class, 'store'])->middleware('can:branches.manage')->name('branches.store');
        Route::get('/sucursales/{branch}', [BranchController::class, 'show'])->name('branches.show');
        Route::get('/sucursales/{branch}/editar', [BranchController::class, 'edit'])->middleware('can:branches.manage')->name('branches.edit');
        Route::put('/sucursales/{branch}', [BranchController::class, 'update'])->middleware('can:branches.manage')->name('branches.update');
        Route::post('/sucursales/{branch}/archivar', [BranchController::class, 'archive'])->middleware('can:branches.manage')->name('branches.archive');
        Route::post('/sucursales/{branch}/reactivar', [BranchController::class, 'restore'])->middleware('can:branches.manage')->name('branches.restore');

        Route::post('/sucursales/{branch}/puntos-de-venta', [PointOfSaleController::class, 'store'])->middleware('can:pos.manage')->name('pos.store');
        Route::put('/puntos-de-venta/{pointOfSale}', [PointOfSaleController::class, 'update'])->middleware('can:pos.manage')->name('pos.update');
        Route::post('/puntos-de-venta/{pointOfSale}/archivar', [PointOfSaleController::class, 'archive'])->middleware('can:pos.manage')->name('pos.archive');
    });

    Route::middleware('can:users.view')->group(function () {
        Route::get('/usuarios', [MemberController::class, 'index'])->name('users.index');
        Route::get('/usuarios/{member}', [MemberController::class, 'edit'])->name('users.edit');
        Route::put('/usuarios/{member}', [MemberController::class, 'update'])->middleware('can:users.manage')->name('users.update');
        Route::post('/usuarios/{member}/suspender', [MemberController::class, 'suspend'])->middleware('can:users.manage')->name('users.suspend');
        Route::post('/usuarios/{member}/reactivar', [MemberController::class, 'reactivate'])->middleware('can:users.manage')->name('users.reactivate');

        Route::post('/invitaciones', [InvitationController::class, 'store'])->middleware('can:users.invite')->name('invitations.store');
        Route::delete('/invitaciones/{invitation}', [InvitationController::class, 'destroy'])->middleware('can:users.invite')->name('invitations.destroy');
    });

    Route::middleware('can:roles.view')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('/roles/nuevo', [RoleController::class, 'create'])->middleware('can:roles.manage')->name('roles.create');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:roles.manage')->name('roles.store');
        Route::get('/roles/{role}', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.manage')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.manage')->name('roles.destroy');
    });

    Route::get('/auditoria', AuditLogController::class)->middleware('can:audit.view')->name('audit.index');

    // Módulos de negocio (catálogo, terceros, inventario, caja, ventas, compras, cuentas, gastos, reportes).
    require __DIR__.'/business.php';
});
