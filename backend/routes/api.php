<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PartController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PublicAppointmentController;
use App\Http\Controllers\Api\RepairOrderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SystemSettingController;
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

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/notifications', [NotificationController::class, 'index']);

    Route::get('/settings', [SystemSettingController::class, 'show'])->middleware('role:admin,manager');
    Route::put('/settings', [SystemSettingController::class, 'update'])->middleware('role:admin,manager');

    Route::apiResource('users', UserController::class)->middleware('role:admin,manager');
    Route::apiResource('employees', EmployeeController::class)->middleware('role:admin,manager,service_advisor,staff');
    Route::apiResource('customers', CustomerController::class)->middleware('role:admin,manager,service_advisor,staff,cashier');
    Route::apiResource('vehicles', VehicleController::class)->middleware('role:admin,manager,service_advisor,staff,cashier');
    Route::apiResource('services', ServiceController::class);
    Route::apiResource('repair-orders', RepairOrderController::class);
    Route::patch('/repair-orders/{repairOrder}/status', [RepairOrderController::class, 'updateStatus']);
    Route::post('/repair-orders/{repairOrder}/confirm', [RepairOrderController::class, 'confirm'])->middleware('role:admin,manager,service_advisor,staff');
    Route::post('/repair-orders/{repairOrder}/check-in', [RepairOrderController::class, 'checkIn'])->middleware('role:admin,manager,service_advisor,staff');
    Route::post('/repair-orders/{repairOrder}/check-out', [RepairOrderController::class, 'checkOut'])->middleware('role:admin,manager,service_advisor,staff');
    Route::apiResource('parts', PartController::class);
    Route::post('/parts/{part}/stock-adjustment', [PartController::class, 'adjustStock'])->middleware('role:admin,manager,service_advisor,staff');
    Route::get('/parts/{part}/stock-adjustments', [PartController::class, 'stockHistory'])->middleware('role:admin,manager,service_advisor,staff');
    Route::apiResource('suppliers', SupplierController::class)->middleware('role:admin,manager,service_advisor,staff');
    Route::apiResource('invoices', InvoiceController::class)->middleware('role:admin,manager,cashier,service_advisor,staff');
    Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'sendReceipt'])->middleware('role:admin,manager,cashier,service_advisor,staff');
    Route::apiResource('payments', PaymentController::class)->middleware('role:admin,manager,cashier,service_advisor,staff');
    Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse'])->middleware('role:admin,manager,cashier');

    Route::get('/reports/dashboard', [ReportController::class, 'dashboard']);
    Route::get('/reports/sales', [ReportController::class, 'sales'])->middleware('role:admin,manager,cashier');
    Route::get('/reports/repairs', [ReportController::class, 'repairs']);
    Route::get('/reports/inventory', [ReportController::class, 'inventory']);
    Route::get('/reports/analytics', [ReportController::class, 'analytics'])->middleware('role:admin,manager,cashier');
});
