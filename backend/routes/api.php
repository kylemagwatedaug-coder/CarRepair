<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\PartController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PublicAppointmentController;
use App\Http\Controllers\Api\RepairOrderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::prefix('public')->group(function () {
    Route::get('/services', [PublicAppointmentController::class, 'services']);
    Route::get('/mechanics', [PublicAppointmentController::class, 'mechanics']);
    Route::get('/appointments/slots', [PublicAppointmentController::class, 'slots']);
    Route::post('/appointments', [PublicAppointmentController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/appointments', [PublicAppointmentController::class, 'lookup'])->middleware('throttle:30,1');
    Route::post('/appointments/{repairOrder}/cancel', [PublicAppointmentController::class, 'cancel'])->middleware('throttle:20,1');
    Route::patch('/appointments/{repairOrder}/reschedule', [PublicAppointmentController::class, 'reschedule'])->middleware('throttle:20,1');
});

Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::apiResource('users', UserController::class);
    Route::get('/employees/mechanics', [EmployeeController::class, 'mechanics']);
    Route::apiResource('employees', EmployeeController::class);
    Route::apiResource('customers', CustomerController::class);
    Route::apiResource('vehicles', VehicleController::class);
    Route::apiResource('services', ServiceController::class);
    Route::apiResource('repair-orders', RepairOrderController::class);
    Route::patch('/repair-orders/{repairOrder}/status', [RepairOrderController::class, 'updateStatus']);
    Route::post('/repair-orders/{repairOrder}/confirm', [RepairOrderController::class, 'confirm']);
    Route::apiResource('parts', PartController::class);
    Route::post('/parts/{part}/stock-adjustment', [PartController::class, 'adjustStock']);
    Route::get('/parts/{part}/stock-adjustments', [PartController::class, 'stockHistory']);
    Route::apiResource('suppliers', SupplierController::class);
    Route::apiResource('invoices', InvoiceController::class);
    Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'sendReceipt']);
    Route::apiResource('payments', PaymentController::class);
    Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse']);

    Route::get('/reports/dashboard', [ReportController::class, 'dashboard']);
    Route::get('/reports/sales', [ReportController::class, 'sales']);
    Route::get('/reports/repairs', [ReportController::class, 'repairs']);
    Route::get('/reports/inventory', [ReportController::class, 'inventory']);
    Route::get('/reports/analytics', [ReportController::class, 'analytics']);
});
