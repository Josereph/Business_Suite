<?php

use App\Modules\Catalog\Http\Controllers\CatalogSetupController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Catalog\Http\Controllers\ProductImportController;
use App\Modules\Expenses\Http\Controllers\ExpenseController;
use App\Modules\Inventory\Http\Controllers\InventoryDocumentController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Parties\Http\Controllers\CustomerController;
use App\Modules\Parties\Http\Controllers\SupplierController;
use App\Modules\Purchasing\Http\Controllers\PurchaseController;
use App\Modules\Receivables\Http\Controllers\AccountsController;
use App\Modules\Reports\Http\Controllers\ReportController;
use App\Modules\Sales\Http\Controllers\PosController;
use App\Modules\Sales\Http\Controllers\QuoteController;
use App\Modules\Sales\Http\Controllers\SaleController;
use App\Modules\Treasury\Http\Controllers\CashController;
use App\Modules\Treasury\Http\Controllers\PaymentMethodController;
use Illuminate\Support\Facades\Route;

/*
| Rutas de los módulos de negocio. Se cargan DENTRO del grupo del área de
| empresa (auth, verified, tenant, subscription): cada ruta añade su permiso.
*/

// ---------------------------------------------------------------- Catálogo
Route::middleware('can:catalog.view')->group(function () {
    Route::get('/productos', [ProductController::class, 'index'])->name('products.index');
    Route::get('/productos/buscar', [ProductController::class, 'search'])->middleware('throttle:120,1')->name('products.search');
    Route::get('/productos/nuevo', [ProductController::class, 'create'])->middleware('can:catalog.manage')->name('products.create');
    Route::post('/productos', [ProductController::class, 'store'])->middleware('can:catalog.manage')->name('products.store');
    Route::get('/productos/importar', [ProductImportController::class, 'create'])->middleware('can:catalog.import')->name('products.import');
    Route::get('/productos/importar/plantilla', [ProductImportController::class, 'template'])->middleware('can:catalog.import')->name('products.import.template');
    Route::post('/productos/importar/vista-previa', [ProductImportController::class, 'preview'])->middleware(['can:catalog.import', 'throttle:20,1'])->name('products.import.preview');
    Route::post('/productos/importar/confirmar', [ProductImportController::class, 'store'])->middleware('can:catalog.import')->name('products.import.store');
    Route::get('/productos/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/productos/{product}/editar', [ProductController::class, 'edit'])->middleware('can:catalog.manage')->name('products.edit');
    Route::put('/productos/{product}', [ProductController::class, 'update'])->middleware('can:catalog.manage')->name('products.update');
    Route::post('/productos/{product}/archivar', [ProductController::class, 'archive'])->middleware('can:catalog.manage')->name('products.archive');
    Route::post('/productos/{product}/presentaciones', [ProductController::class, 'storePresentation'])->middleware('can:catalog.manage')->name('presentations.store');
    Route::put('/presentaciones/{presentation}', [ProductController::class, 'updatePresentation'])->middleware('can:catalog.manage')->name('presentations.update');

    Route::get('/catalogo/configuracion', [CatalogSetupController::class, 'index'])->name('catalog.setup');
    Route::post('/catalogo/configuracion/{type}', [CatalogSetupController::class, 'store'])->whereIn('type', ['category', 'brand', 'unit'])->middleware('can:catalog.manage')->name('catalog.setup.store');
    Route::put('/catalogo/configuracion/{type}/{ulid}', [CatalogSetupController::class, 'update'])->whereIn('type', ['category', 'brand', 'unit'])->middleware('can:catalog.manage')->name('catalog.setup.update');
    Route::post('/catalogo/impuestos', [CatalogSetupController::class, 'saveTax'])->middleware('can:taxes.manage')->name('taxes.store');
    Route::put('/catalogo/impuestos/{ulid}', [CatalogSetupController::class, 'saveTax'])->middleware('can:taxes.manage')->name('taxes.update');
});

// ---------------------------------------------------------------- Clientes y proveedores
Route::middleware('can:customers.view')->group(function () {
    Route::get('/clientes', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/clientes/buscar', [CustomerController::class, 'search'])->middleware('throttle:120,1')->name('customers.search');
    Route::get('/clientes/nuevo', [CustomerController::class, 'create'])->middleware('can:customers.manage')->name('customers.create');
    Route::post('/clientes', [CustomerController::class, 'store'])->middleware('can:customers.manage')->name('customers.store');
    Route::post('/clientes/rapido', [CustomerController::class, 'quickStore'])->middleware('can:customers.manage')->name('customers.quick');
    Route::get('/clientes/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('/clientes/{customer}/editar', [CustomerController::class, 'edit'])->middleware('can:customers.manage')->name('customers.edit');
    Route::put('/clientes/{customer}', [CustomerController::class, 'update'])->middleware('can:customers.manage')->name('customers.update');
    Route::post('/clientes/{customer}/archivar', [CustomerController::class, 'archive'])->middleware('can:customers.manage')->name('customers.archive');
    Route::post('/clientes/{customer}/notas', [CustomerController::class, 'note'])->middleware('can:customers.manage')->name('customers.note');
});

Route::middleware('can:suppliers.view')->group(function () {
    Route::get('/proveedores', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('/proveedores/nuevo', [SupplierController::class, 'create'])->middleware('can:suppliers.manage')->name('suppliers.create');
    Route::post('/proveedores', [SupplierController::class, 'store'])->middleware('can:suppliers.manage')->name('suppliers.store');
    Route::get('/proveedores/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
    Route::get('/proveedores/{supplier}/editar', [SupplierController::class, 'edit'])->middleware('can:suppliers.manage')->name('suppliers.edit');
    Route::put('/proveedores/{supplier}', [SupplierController::class, 'update'])->middleware('can:suppliers.manage')->name('suppliers.update');
    Route::post('/proveedores/{supplier}/archivar', [SupplierController::class, 'archive'])->middleware('can:suppliers.manage')->name('suppliers.archive');
});

// ---------------------------------------------------------------- Inventario
Route::middleware('can:inventory.view')->group(function () {
    Route::get('/inventario', [StockController::class, 'index'])->name('stock.index');
    Route::get('/inventario/kardex/{product}', [StockController::class, 'kardex'])->name('stock.kardex');

    Route::get('/inventario/ajustes', [InventoryDocumentController::class, 'adjustments'])->name('adjustments.index');
    Route::get('/inventario/ajustes/nuevo', [InventoryDocumentController::class, 'createAdjustment'])->middleware('can:inventory.adjust')->name('adjustments.create');
    Route::post('/inventario/ajustes', [InventoryDocumentController::class, 'storeAdjustment'])->middleware('can:inventory.adjust')->name('adjustments.store');
    Route::get('/inventario/ajustes/{adjustment}', [InventoryDocumentController::class, 'showAdjustment'])->name('adjustments.show');

    Route::get('/inventario/transferencias', [InventoryDocumentController::class, 'transfers'])->name('transfers.index');
    Route::get('/inventario/transferencias/nueva', [InventoryDocumentController::class, 'createTransfer'])->middleware('can:inventory.transfer')->name('transfers.create');
    Route::post('/inventario/transferencias', [InventoryDocumentController::class, 'storeTransfer'])->middleware('can:inventory.transfer')->name('transfers.store');
    Route::get('/inventario/transferencias/{transfer}', [InventoryDocumentController::class, 'showTransfer'])->name('transfers.show');
    Route::post('/inventario/transferencias/{transfer}/recibir', [InventoryDocumentController::class, 'receiveTransfer'])->middleware('can:inventory.transfer')->name('transfers.receive');

    Route::get('/inventario/conteos', [InventoryDocumentController::class, 'counts'])->name('counts.index');
    Route::post('/inventario/conteos', [InventoryDocumentController::class, 'storeCount'])->middleware('can:inventory.count')->name('counts.store');
    Route::get('/inventario/conteos/{count}', [InventoryDocumentController::class, 'showCount'])->name('counts.show');
    Route::put('/inventario/conteos/{count}', [InventoryDocumentController::class, 'saveCount'])->middleware('can:inventory.count')->name('counts.save');
});

// ---------------------------------------------------------------- Caja y métodos de pago
Route::middleware('can:cash.operate')->group(function () {
    Route::get('/caja', [CashController::class, 'mine'])->name('cash.mine');
    Route::post('/caja/abrir', [CashController::class, 'open'])->name('cash.open');
    Route::post('/caja/movimiento', [CashController::class, 'movement'])->middleware('can:cash.movements')->name('cash.movement');
    Route::post('/caja/cerrar', [CashController::class, 'close'])->name('cash.close');
});
Route::get('/caja/turnos', [CashController::class, 'index'])->middleware('can:cash.operate')->name('cash.index');
Route::get('/caja/turnos/{session}', [CashController::class, 'show'])->middleware('can:cash.operate')->name('cash.show');
Route::get('/metodos-de-pago', [PaymentMethodController::class, 'index'])->middleware('can:payment_methods.manage')->name('payment-methods.index');
Route::post('/metodos-de-pago', [PaymentMethodController::class, 'store'])->middleware('can:payment_methods.manage')->name('payment-methods.store');
Route::post('/metodos-de-pago/{method}/estado', [PaymentMethodController::class, 'toggle'])->middleware('can:payment_methods.manage')->name('payment-methods.toggle');

// ---------------------------------------------------------------- Punto de venta y ventas
Route::middleware('can:sales.create')->group(function () {
    Route::get('/pos', [PosController::class, 'terminal'])->name('pos.terminal');
    Route::post('/pos/ventas', [PosController::class, 'confirm'])->middleware('throttle:60,1')->name('pos.confirm');
    Route::post('/pos/vista-previa', [PosController::class, 'preview'])->name('pos.preview');
    Route::get('/pos/estado', [PosController::class, 'status'])->name('pos.status');
    Route::post('/pos/en-espera', [PosController::class, 'hold'])->name('pos.hold');
    Route::get('/pos/en-espera/{held}', [PosController::class, 'held'])->name('pos.held');
    Route::delete('/pos/en-espera/{held}', [PosController::class, 'discardHeld'])->name('pos.held.discard');
});

Route::middleware('can:sales.view')->group(function () {
    Route::get('/ventas', [SaleController::class, 'index'])->name('sales.index');
    Route::get('/ventas/devoluciones', [SaleController::class, 'returns'])->name('sales.returns');
    Route::get('/ventas/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::get('/ventas/{sale}/comprobante', [SaleController::class, 'ticket'])->name('sales.ticket');
    Route::post('/ventas/{sale}/anular', [SaleController::class, 'void'])->middleware('can:sales.void')->name('sales.void');
    Route::post('/ventas/{sale}/devolucion', [SaleController::class, 'storeReturn'])->middleware('can:sales.return')->name('sales.return');
});

Route::middleware('can:quotes.manage')->group(function () {
    Route::get('/cotizaciones', [QuoteController::class, 'index'])->name('quotes.index');
    Route::get('/cotizaciones/nueva', [QuoteController::class, 'create'])->name('quotes.create');
    Route::post('/cotizaciones', [QuoteController::class, 'store'])->name('quotes.store');
    Route::get('/cotizaciones/{quote}', [QuoteController::class, 'show'])->name('quotes.show');
    Route::get('/cotizaciones/{quote}/editar', [QuoteController::class, 'edit'])->name('quotes.edit');
    Route::put('/cotizaciones/{quote}', [QuoteController::class, 'update'])->name('quotes.update');
    Route::post('/cotizaciones/{quote}/cancelar', [QuoteController::class, 'cancel'])->name('quotes.cancel');
});

// ---------------------------------------------------------------- Compras
Route::middleware('can:purchases.view')->group(function () {
    Route::get('/compras/ordenes', [PurchaseController::class, 'orders'])->name('purchase-orders.index');
    Route::get('/compras/ordenes/nueva', [PurchaseController::class, 'createOrder'])->middleware('can:purchases.manage')->name('purchase-orders.create');
    Route::post('/compras/ordenes', [PurchaseController::class, 'storeOrder'])->middleware('can:purchases.manage')->name('purchase-orders.store');
    Route::get('/compras/ordenes/{order}', [PurchaseController::class, 'showOrder'])->name('purchase-orders.show');
    Route::post('/compras/ordenes/{order}/cancelar', [PurchaseController::class, 'cancelOrder'])->middleware('can:purchases.manage')->name('purchase-orders.cancel');

    Route::get('/compras', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::get('/compras/nueva', [PurchaseController::class, 'create'])->middleware('can:purchases.receive')->name('purchases.create');
    Route::post('/compras', [PurchaseController::class, 'store'])->middleware('can:purchases.receive')->name('purchases.store');
    Route::get('/compras/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
    Route::post('/compras/{purchase}/devolucion', [PurchaseController::class, 'storeReturn'])->middleware('can:purchases.return')->name('purchases.return');
});

// ---------------------------------------------------------------- Cuentas por cobrar y por pagar
Route::middleware('can:receivables.view')->group(function () {
    Route::get('/cuentas-por-cobrar', [AccountsController::class, 'receivables'])->name('receivables.index');
});
Route::middleware('can:receivables.collect')->group(function () {
    Route::get('/cuentas-por-cobrar/cobrar/{customer}', [AccountsController::class, 'collectForm'])->name('receivables.collect');
    Route::post('/cuentas-por-cobrar/cobrar/{customer}', [AccountsController::class, 'collect'])->name('receivables.store');
    Route::get('/cuentas-por-cobrar/recibos/{payment}', [AccountsController::class, 'receipt'])->name('receivables.receipt');
});
Route::middleware('can:payables.view')->group(function () {
    Route::get('/cuentas-por-pagar', [AccountsController::class, 'payables'])->name('payables.index');
    Route::get('/cuentas-por-pagar/pagar/{supplier}', [AccountsController::class, 'payForm'])->middleware('can:payables.pay')->name('payables.pay');
    Route::post('/cuentas-por-pagar/pagar/{supplier}', [AccountsController::class, 'pay'])->middleware('can:payables.pay')->name('payables.store');
});

// ---------------------------------------------------------------- Gastos
Route::middleware('can:expenses.view')->group(function () {
    Route::get('/gastos', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/gastos', [ExpenseController::class, 'store'])->middleware('can:expenses.manage')->name('expenses.store');
    Route::post('/gastos/categorias', [ExpenseController::class, 'storeCategory'])->middleware('can:expenses.manage')->name('expenses.categories.store');
    Route::post('/gastos/{expense}/anular', [ExpenseController::class, 'void'])->middleware('can:expenses.manage')->name('expenses.void');
});

// ---------------------------------------------------------------- Reportes
Route::middleware('can:reports.view')->group(function () {
    Route::get('/reportes/{report?}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/reportes/{report}/exportar', [ReportController::class, 'export'])->middleware(['can:reports.export', 'throttle:30,1'])->name('reports.export');
});
