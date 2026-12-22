<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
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
use App\Http\Controllers\Api\WorkflowSupportController;
use App\Http\Controllers\Api\WalkInController;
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
    Route::get('/repair-photos/{repairPhoto}', [WorkflowSupportController::class, 'showPublicPhoto'])->name('public.repair-photos.show')->middleware(['signed', 'throttle:60,1']);
    Route::post('/appointments/{repairOrder}/cancel', [PublicAppointmentController::class, 'cancel'])->middleware('throttle:20,1');
    Route::patch('/appointments/{repairOrder}/reschedule', [PublicAppointmentController::class, 'reschedule'])->middleware('throttle:20,1');
});

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/register/staff', [AuthController::class, 'registerStaffAccount'])->middleware('throttle:5,1');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::get('/employees/mechanics', [EmployeeController::class, 'mechanics']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/backups/download', [BackupController::class, 'download'])->middleware('role:admin');
    Route::post('/backups/restore', [BackupController::class, 'restore'])->middleware('role:admin');
    Route::get('/audit-logs', [WorkflowSupportController::class, 'auditLogs'])->middleware('role:admin,manager');
    Route::get('/appointment-waitlist', [WorkflowSupportController::class, 'waitlist'])->middleware('permission:can_manage_repairs');
    Route::post('/appointment-waitlist', [WorkflowSupportController::class, 'createWaitlistEntry'])->middleware('permission:can_manage_repairs');
    Route::patch('/appointment-waitlist/{appointmentWaitlist}', [WorkflowSupportController::class, 'updateWaitlistEntry'])->middleware('permission:can_manage_repairs');
    Route::put('/appointment-waitlist/{appointmentWaitlist}', [WorkflowSupportController::class, 'saveWaitlistEntry'])->middleware('permission:can_manage_repairs');
    Route::get('/parts-requests', [WorkflowSupportController::class, 'partsRequests']);
    Route::get('/repair-photos/{repairPhoto}', [WorkflowSupportController::class, 'showPhoto']);
    Route::post('/parts-requests', [WorkflowSupportController::class, 'createPartsRequest'])->middleware('permission:can_manage_repairs');
    Route::patch('/parts-requests/{partsRequest}', [WorkflowSupportController::class, 'reviewPartsRequest'])->middleware('permission:can_approve_parts_requests');
    Route::put('/parts-requests/{partsRequest}', [WorkflowSupportController::class, 'reviewPartsRequest'])->middleware('permission:can_approve_parts_requests');
    Route::post('/repair-orders/{repairOrder}/work/start', [WorkflowSupportController::class, 'startWork']);
    Route::post('/repair-orders/{repairOrder}/work/stop', [WorkflowSupportController::class, 'stopWork']);
    Route::get('/repair-orders/{repairOrder}/work/sessions', [WorkflowSupportController::class, 'workSessions']);
    Route::get('/repair-orders/{repairOrder}/photos', [WorkflowSupportController::class, 'photos']);
    Route::post('/repair-orders/{repairOrder}/photos', [WorkflowSupportController::class, 'uploadPhoto']);

    Route::get('/settings', [SystemSettingController::class, 'show'])->middleware('permission:can_manage_settings');
    Route::put('/settings', [SystemSettingController::class, 'update'])->middleware('permission:can_manage_settings');

    Route::apiResource('users', UserController::class)->middleware('permission:can_manage_users');
    Route::post('/users/{user}/approve-registration', [UserController::class, 'approveRegistration'])->middleware('role:admin');
    Route::post('/users/{user}/reject-registration', [UserController::class, 'rejectRegistration'])->middleware('role:admin');
    Route::apiResource('employees', EmployeeController::class);
    Route::apiResource('customers', CustomerController::class)->middleware('permission:can_view_customers');
    Route::apiResource('vehicles', VehicleController::class)->middleware('permission:can_view_customers');
    Route::apiResource('services', ServiceController::class);
    Route::apiResource('repair-orders', RepairOrderController::class);
    Route::post('/repair-orders/walk-in', [WalkInController::class, 'store'])->middleware('permission:can_manage_repairs');
    Route::patch('/repair-orders/{repairOrder}/status', [RepairOrderController::class, 'updateStatus']);
    Route::post('/repair-orders/{repairOrder}/confirm', [RepairOrderController::class, 'confirm'])->middleware('role:admin,manager,service_advisor,staff');
    Route::post('/repair-orders/{repairOrder}/check-in', [RepairOrderController::class, 'checkIn'])->middleware('role:admin,manager,service_advisor,staff');
    Route::post('/repair-orders/{repairOrder}/check-out', [RepairOrderController::class, 'checkOut'])->middleware('role:admin,manager,service_advisor,staff');
    Route::apiResource('parts', PartController::class);
    Route::post('/parts/{part}/stock-adjustment', [PartController::class, 'adjustStock'])->middleware('role:admin,manager,service_advisor,staff');
    Route::get('/parts/{part}/stock-adjustments', [PartController::class, 'stockHistory'])->middleware('role:admin,manager,service_advisor,staff');
    Route::apiResource('suppliers', SupplierController::class);
    Route::apiResource('invoices', InvoiceController::class)->middleware('permission:can_process_payments');
    Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'sendReceipt'])->middleware('permission:can_process_payments');
    Route::apiResource('payments', PaymentController::class)->middleware('permission:can_process_payments');
    Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse'])->middleware('permission:can_process_payments');

    Route::get('/reports/dashboard', [ReportController::class, 'dashboard']);
    Route::get('/reports/sales', [ReportController::class, 'sales'])->middleware('permission:can_view_financial_reports');
    Route::get('/reports/repairs', [ReportController::class, 'repairs'])->middleware('permission:can_view_repair_reports');
    Route::get('/reports/inventory', [ReportController::class, 'inventory'])->middleware('permission:can_view_inventory_reports');
    Route::get('/reports/analytics', [ReportController::class, 'analytics'])->middleware('permission:can_view_financial_reports');
});
