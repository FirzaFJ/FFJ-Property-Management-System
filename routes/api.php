<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FinancialReportController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\LeaseController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\MidtransNotificationController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
// Public Midtrans Webhook (Tanpa Auth Sanctum)
Route::post('/webhooks/payment', [WebhookController::class, 'handleMidtransNotification']);

// Endpoint Webhook Midtrans (Pastikan tidak dilindungi Sanctum auth)
Route::post('/midtrans/notification', [MidtransNotificationController::class, 'handle']);

// Protected Routes (Memerlukan Token Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    // Get Current Authenticated User
    Route::get('/user', function (Request $request) {
        return response()->json([
            'success' => true,
            'data' => $request->user(),
        ]);
    });

    Route::middleware('role:landlord')->group(function () {
        Route::get('/reports/financial', [FinancialReportController::class, 'index']);
        Route::get('/reports/financial/export', [FinancialReportController::class, 'export']);

        // data tenant untuk sewa unit kamar
        Route::get('/tenants', [TenantController::class, 'index']);

        // data tenant yang sedang aktif menyewa unit kamar
        Route::get('/tenants/active', [TenantController::class, 'tenantsActive']);

        // store sewa unit kamar
        Route::post('/leases', [LeaseController::class, 'store']);

        // batal sewa unit kamar
        Route::post('/units/{unitId}/terminate-lease', [LeaseController::class, 'terminateByUnit']);

        // CRUD Properti
        Route::apiResource('properties', PropertyController::class);

        // CRUD Unit Kamar (Nested: /api/properties/{property}/units)
        Route::apiResource('properties.units', UnitController::class);

        // Management Invoice
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::put('/invoices/{id}/pay', [InvoiceController::class, 'markAsPaid']);
        Route::put('/invoices/{id}/unpay', [InvoiceController::class, 'unpay']);
        Route::post('/invoices/{id}/renew', [InvoiceController::class, 'renew']);
        Route::post('/invoices/{id}/checkout', [InvoiceController::class, 'checkOut']);
        Route::get('/invoices/{id}', [InvoiceController::class, 'show']);
        Route::get('/invoices/{id}/download-pdf', [InvoiceController::class, 'downloadPdf']);

        // Maintenance Tiket
        Route::get('/maintenance', [MaintenanceController::class, 'index']);
        Route::put('/maintenance/{id}/status', [MaintenanceController::class, 'updateStatus']);
        Route::delete('/maintenance/{id}', [MaintenanceController::class, 'destroy']);

        // Route Settings
        Route::get('/settings', [SettingsController::class, 'show']);
        Route::put('/settings', [SettingsController::class, 'update']);
    });

    Route::middleware('role:landlord,tenant')->post(
        '/invoices/{invoice}/snap-token',
        [InvoiceController::class, 'getSnapToken']
    );
    Route::middleware('role:landlord,tenant')->post(
        '/invoices/{invoice}/sync-payment',
        [InvoiceController::class, 'syncPaymentStatus']
    );

    Route::middleware('role:tenant')->prefix('tenant')->group(function () {
        Route::get('/dashboard', [TenantController::class, 'dashboardData']);
        Route::get('/invoices', [TenantController::class, 'tenantInvoices']);
        Route::get('/maintenance', [TenantController::class, 'tenantMaintenance']);
        Route::post('/maintenance', [TenantController::class, 'storeMaintenance']);
    });
});
