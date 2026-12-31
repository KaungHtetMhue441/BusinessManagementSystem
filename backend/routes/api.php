<?php

use App\Enums\Permission;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CreditApprovalController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DebtController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\KtvController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PurchaseController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RestaurantTableController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('dashboard/summary', [DashboardController::class, 'summary']);
    Route::put('auth/password', [AuthController::class, 'updatePassword'])->middleware('throttle:password')->name('auth.password');

    $can = fn (Permission $permission): string => PermissionMiddleware::using($permission);

    Route::get('users', [UserController::class, 'index'])->middleware($can(Permission::UsersView));
    Route::post('users', [UserController::class, 'store'])->middleware($can(Permission::UsersCreate));
    Route::put('users/{user}', [UserController::class, 'update'])->middleware($can(Permission::UsersUpdate));
    Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->middleware($can(Permission::UsersUpdate));
    Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->middleware($can(Permission::UsersAssignRoles));
    Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])->middleware($can(Permission::UsersUpdate));

    Route::get('customers', [CustomerController::class, 'index'])->middleware($can(Permission::CustomersView));
    Route::post('customers', [CustomerController::class, 'store'])->middleware($can(Permission::CustomersCreate));
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware($can(Permission::CustomersView));
    Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware($can(Permission::CustomersUpdate));
    Route::put('customers/{customer}/credit-limit', [CustomerController::class, 'updateCreditLimit'])->middleware($can(Permission::CustomersManageCreditLimit));

    Route::get('customers/{customer}/debts', [DebtController::class, 'index'])->middleware($can(Permission::CustomersView));
    Route::get('customers/{customer}/transactions', [DebtController::class, 'transactions'])->middleware($can(Permission::CustomersView));
    Route::post('customers/{customer}/opening-balances', [DebtController::class, 'storeOpeningBalance'])->middleware($can(Permission::CustomersManageCreditLimit));
    Route::post('debts/{debt}/cancel', [DebtController::class, 'cancelOpeningBalance'])->middleware($can(Permission::CustomersManageCreditLimit));
    Route::post('customers/{customer}/repayments', [DebtController::class, 'repay'])->middleware($can(Permission::PaymentsCreate));
    Route::post('payments/{payment}/reverse', [DebtController::class, 'reverse'])->middleware($can(Permission::PaymentsReverse));
    Route::get('payment-methods', [DebtController::class, 'paymentMethods'])->middleware($can(Permission::PaymentsCreate));

    Route::get('categories', [CatalogController::class, 'categories'])->middleware($can(Permission::ProductsView));
    Route::post('categories', [CatalogController::class, 'saveCategory'])->middleware($can(Permission::ProductsCreate));
    Route::put('categories/{category}', [CatalogController::class, 'saveCategory'])->middleware($can(Permission::ProductsUpdate));
    Route::get('units', [CatalogController::class, 'units'])->middleware($can(Permission::ProductsView));
    Route::post('units', [CatalogController::class, 'saveUnit'])->middleware($can(Permission::ProductsCreate));
    Route::get('suppliers', [CatalogController::class, 'suppliers'])->middleware($can(Permission::PurchasesView));
    Route::post('suppliers', [CatalogController::class, 'saveSupplier'])->middleware($can(Permission::PurchasesCreate));
    Route::put('suppliers/{supplier}', [CatalogController::class, 'saveSupplier'])->middleware($can(Permission::PurchasesUpdate));

    Route::get('products', [ProductController::class, 'index'])->middleware($can(Permission::ProductsView));
    Route::get('product-options', [ProductController::class, 'options'])->middleware($can(Permission::ProductsView));
    Route::post('products', [ProductController::class, 'store'])->middleware($can(Permission::ProductsCreate));
    Route::put('products/{product}', [ProductController::class, 'update'])->middleware($can(Permission::ProductsUpdate));
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->middleware($can(Permission::ProductsDelete));
    Route::get('products/{product}/prices', [ProductController::class, 'prices'])->middleware($can(Permission::InventoryView));
    Route::get('products/{product}/movements', [InventoryController::class, 'movements'])->middleware($can(Permission::InventoryView));

    Route::get('inventory/summary', [InventoryController::class, 'summary'])->middleware($can(Permission::InventoryView));
    Route::post('stock-usages', [InventoryController::class, 'usage'])->middleware($can(Permission::InventoryRecordUsage));
    Route::post('stock-adjustments', [InventoryController::class, 'adjustment'])->middleware($can(Permission::InventoryAdjust));

    Route::get('purchases', [PurchaseController::class, 'index'])->middleware($can(Permission::PurchasesView));
    Route::post('purchases', [PurchaseController::class, 'store'])->middleware($can(Permission::PurchasesCreate));
    Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->middleware($can(Permission::PurchasesView));
    Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->middleware($can(Permission::PurchasesUpdate));
    Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->middleware($can(Permission::PurchasesReceive));
    Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->middleware($can(Permission::PurchasesCancel));

    Route::post('purchases/{purchase}/returns', [PurchaseController::class, 'storeReturn'])->middleware([$can(Permission::PurchasesView), $can(Permission::PurchasesReturn)]);

    Route::get('orders', [OrderController::class, 'index'])->middleware($can(Permission::OrdersView));
    Route::get('ktv/rooms', [KtvController::class, 'rooms'])->middleware($can(Permission::KtvView));
    Route::post('ktv/rooms', [KtvController::class, 'storeRoom'])->middleware($can(Permission::KtvManageRooms));
    Route::put('ktv/rooms/{room}', [KtvController::class, 'updateRoom'])->middleware($can(Permission::KtvManageRooms));
    Route::get('ktv/companions', [KtvController::class, 'companions'])->middleware($can(Permission::KtvView));
    Route::get('ktv/sessions', [KtvController::class, 'sessions'])->middleware($can(Permission::KtvView));
    Route::post('ktv/companions', [KtvController::class, 'storeCompanion'])->middleware($can(Permission::KtvManageCompanions));
    Route::put('ktv/companions/{companion}', [KtvController::class, 'updateCompanion'])->middleware($can(Permission::KtvManageCompanions));
    Route::get('ktv/sessions/{session}', [KtvController::class, 'show'])->middleware($can(Permission::KtvView));
    Route::post('ktv/sessions', [KtvController::class, 'open'])->middleware($can(Permission::KtvOperate));
    Route::post('ktv/sessions/{session}/companions', [KtvController::class, 'addCompanion'])->middleware($can(Permission::KtvOperate));
    Route::post('ktv/sessions/{session}/switch-room', [KtvController::class, 'switchRoom'])->middleware($can(Permission::KtvOperate));
    Route::post('ktv/sessions/{session}/close', [KtvController::class, 'close'])->middleware($can(Permission::KtvOperate));
    Route::post('ktv/companion-entries/{entry}/void', [KtvController::class, 'voidCompanion'])->middleware($can(Permission::KtvOperate));

    Route::get('restaurant/tables', [RestaurantTableController::class, 'index'])->middleware($can(Permission::RestaurantView));
    Route::post('restaurant/tables', [RestaurantTableController::class, 'store'])->middleware($can(Permission::RestaurantManageTables));
    Route::put('restaurant/tables/{table}', [RestaurantTableController::class, 'update'])->middleware($can(Permission::RestaurantManageTables));

    Route::post('orders', [OrderController::class, 'store'])->middleware($can(Permission::OrdersCreate));
    Route::get('orders/{order}', [OrderController::class, 'show'])->middleware($can(Permission::OrdersView));
    Route::put('orders/{order}', [OrderController::class, 'update'])->middleware($can(Permission::OrdersUpdate));
    Route::post('orders/{order}/complete', [OrderController::class, 'complete'])->middleware([$can(Permission::OrdersUpdate), $can(Permission::PaymentsCreate)]);
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware($can(Permission::OrdersCancel));
    Route::post('orders/{order}/void', [OrderController::class, 'void'])->middleware($can(Permission::OrdersVoid));
    Route::post('orders/{order}/credit-approvals', [CreditApprovalController::class, 'store'])->middleware($can(Permission::OrdersUpdate));
    Route::get('credit-approvals', [CreditApprovalController::class, 'index'])->middleware($can(Permission::CustomersApproveCredit));
    Route::post('credit-approvals/{approval}/decide', [CreditApprovalController::class, 'decide'])->middleware($can(Permission::CustomersApproveCredit));

    Route::get('payments', [PaymentController::class, 'index'])->middleware($can(Permission::PaymentsView));
    Route::post('purchases/{purchase}/payments', [PaymentController::class, 'paySupplier'])->middleware([$can(Permission::PurchasesView), $can(Permission::PaymentsCreate)]);

    Route::get('reports/daily-sales', [ReportController::class, 'dailySales'])->middleware($can(Permission::ReportsView));
    Route::get('reports/product-sales', [ReportController::class, 'productSales'])->middleware($can(Permission::ReportsView));
    Route::get('reports/debt-aging', [ReportController::class, 'debtAging'])->middleware($can(Permission::ReportsView));
    Route::get('reports/stock-valuation', [ReportController::class, 'stockValuation'])->middleware($can(Permission::ReportsView));
    Route::get('reports/stock-movements', [ReportController::class, 'stockMovements'])->middleware($can(Permission::ReportsView));
    Route::get('reports/purchases', [ReportController::class, 'purchases'])->middleware($can(Permission::ReportsView));
    Route::get('reports/customer-statement', [ReportController::class, 'customerStatement'])->middleware($can(Permission::ReportsView));
    Route::get('reports/supplier-payments', [ReportController::class, 'supplierPayments'])->middleware($can(Permission::ReportsView));
    Route::get('audit-logs', [ReportController::class, 'auditLogs'])->middleware($can(Permission::ReportsViewAuditLogs));

    Route::get('roles', [RoleController::class, 'index'])->middleware($can(Permission::RolesView));
    Route::post('roles', [RoleController::class, 'store'])->middleware($can(Permission::RolesCreate));
    Route::put('roles/{role}', [RoleController::class, 'update'])->middleware($can(Permission::RolesUpdate));
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware($can(Permission::RolesDelete));
});
