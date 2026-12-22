<?php

namespace Tests\Feature;

use App\Mail\AppointmentBookedMail;
use App\Mail\AppointmentConfirmedMail;
use App\Mail\InvoiceReceiptMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\PasswordResetCodeMail;
use App\Mail\RepairStatusUpdatedMail;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\RepairOrder;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\CarRepairDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CarRepairApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_me_and_logout_flow(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('secret123'),
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'admin@example.test',
            'password' => 'secret123',
        ]);

        $loginResponse->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);

        $token = $loginResponse->json('token');

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@example.test');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();
    }

    public function test_inactive_user_cannot_login_or_access_api(): void
    {
        $inactive = User::factory()->inactive()->create([
            'email' => 'disabled@example.test',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'disabled@example.test',
            'password' => 'secret123',
        ])->assertStatus(403);

        Sanctum::actingAs($inactive);

        $this->getJson('/api/me')->assertStatus(403);
    }

    public function test_role_policies_restrict_non_manager_actions(): void
    {
        $mechanic = User::factory()->withRole('mechanic')->create();
        Sanctum::actingAs($mechanic);

        $this->postJson('/api/employees', [
            'full_name' => 'Blocked Employee',
            'email' => 'blocked@example.test',
            'position' => 'Mechanic',
            'status' => 'Active',
        ])->assertStatus(403);

        $part = Part::create([
            'sku' => 'TEST-PART-1',
            'name' => 'Spark Plug',
            'stock_qty' => 10,
            'reorder_level' => 2,
            'unit_cost' => 100,
            'unit_price' => 150,
        ]);

        $this->deleteJson("/api/parts/{$part->id}")->assertStatus(403);
    }

    public function test_repair_order_validates_vehicle_owner_and_syncs_stock_and_totals(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $customerA = Customer::create(['full_name' => 'Customer A']);
        $customerB = Customer::create(['full_name' => 'Customer B']);
        $vehicleB = Vehicle::create([
            'customer_id' => $customerB->id,
            'plate_no' => 'XYZ-999',
            'make' => 'Honda',
            'model' => 'Civic',
        ]);
        $mechanic = Employee::create([
            'full_name' => 'Tech One',
            'email' => 'tech@example.test',
            'position' => 'Mechanic',
            'status' => 'Active',
        ]);
        $service = Service::create([
            'name' => 'Tune Up',
            'labor_hours' => 1.5,
            'base_price' => 800,
        ]);
        $part = Part::create([
            'sku' => 'SPK-001',
            'name' => 'Spark Plug Set',
            'stock_qty' => 10,
            'reorder_level' => 3,
            'unit_cost' => 200,
            'unit_price' => 350,
        ]);

        $this->postJson('/api/repair-orders', [
            'customer_id' => $customerA->id,
            'vehicle_id' => $vehicleB->id,
            'status' => 'Pending',
        ])->assertStatus(422);

        $createRes = $this->postJson('/api/repair-orders', [
            'customer_id' => $customerB->id,
            'vehicle_id' => $vehicleB->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'In Progress',
            'services' => [['service_id' => $service->id]],
            'parts' => [['part_id' => $part->id, 'quantity' => 2]],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.labor_total', '800.00')
            ->assertJsonPath('data.parts_total', '700.00');

        $this->assertSame(8, $part->fresh()->stock_qty);

        $orderId = $createRes->json('data.id');

        $this->patchJson("/api/repair-orders/{$orderId}/status", [
            'status' => 'Completed',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Completed');

        $this->assertNotNull(RepairOrder::find($orderId)?->closed_at);
    }

    public function test_stock_adjustment_and_invoice_payment_transactions(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Mail::fake();
        config(['mail.default' => 'smtp']);

        $supplier = Supplier::create(['name' => 'AutoParts Co']);
        $part = Part::create([
            'supplier_id' => $supplier->id,
            'sku' => 'FLT-01',
            'name' => 'Oil Filter',
            'stock_qty' => 3,
            'reorder_level' => 5,
            'unit_cost' => 120,
            'unit_price' => 250,
        ]);

        $this->postJson("/api/parts/{$part->id}/stock-adjustment", [
            'change' => -5,
            'reason' => 'Invalid deduction',
        ])->assertStatus(422);

        $this->postJson("/api/parts/{$part->id}/stock-adjustment", [
            'change' => 5,
            'reason' => 'Restocked',
        ])->assertOk()
            ->assertJsonPath('data.stock_qty', 8);

        $customer = Customer::create(['full_name' => 'Invoice Customer', 'email' => 'invoice-customer@example.test']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'plate_no' => 'INV-101',
            'make' => 'Toyota',
            'model' => 'Wigo',
        ]);
        $order = RepairOrder::create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'Completed',
            'labor_total' => 500,
            'parts_total' => 500,
        ]);

        $invoiceRes = $this->postJson('/api/invoices', [
            'repair_order_id' => $order->id,
            'issued_at' => '2026-12-13',
            'tax' => 120,
            'status' => 'Unpaid',
        ]);

        $invoiceRes->assertStatus(201)
            ->assertJsonPath('data.subtotal', '1000.00')
            ->assertJsonPath('data.total', '1120.00');

        $invoiceId = $invoiceRes->json('data.id');

        $firstPaymentResponse = $this->postJson('/api/payments', [
            'invoice_id' => $invoiceId,
            'paid_at' => '2026-12-13',
            'amount' => 500,
            'method' => 'Cash',
        ])->assertStatus(201)->assertJsonPath('email.status', 'sent');

        Mail::assertSent(PaymentReceiptMail::class, fn (PaymentReceiptMail $mail) =>
            $mail->hasTo('invoice-customer@example.test') && (float) $mail->payment->amount === 500.0
        );
        app(\App\Services\PaymentReceiptNotifier::class)->send(Payment::findOrFail($firstPaymentResponse->json('data.id')));
        Mail::assertSentCount(1);

        $this->assertSame('Partially Paid', Invoice::find($invoiceId)?->status);

        $this->postJson('/api/payments', [
            'invoice_id' => $invoiceId,
            'paid_at' => '2026-12-13',
            'amount' => 700,
            'method' => 'GCash',
        ])->assertStatus(422);

        $paymentRes = $this->postJson('/api/payments', [
            'invoice_id' => $invoiceId,
            'paid_at' => '2026-12-13',
            'amount' => 620,
            'method' => 'GCash',
            'reference_no' => 'GC-12345',
        ]);
        $paymentRes->assertStatus(201);

        $this->assertSame('Paid', Invoice::find($invoiceId)?->status);

        $paymentId = $paymentRes->json('data.id');
        $this->putJson("/api/payments/{$paymentId}", ['amount' => 1])->assertStatus(409);
        $this->deleteJson("/api/payments/{$paymentId}")->assertStatus(409);
        $this->deleteJson("/api/invoices/{$invoiceId}")->assertStatus(409);

        // Audited reversal reverts invoice status and allows replacement payment
        $this->postJson("/api/payments/{$paymentId}/reverse", [
            'reason' => 'Duplicate GCash entry',
        ])->assertOk()
            ->assertJsonPath('data.reversal.reason', 'Duplicate GCash entry');

        $this->assertSame('Partially Paid', Invoice::find($invoiceId)?->status);

        $this->postJson("/api/payments/{$paymentId}/reverse", [
            'reason' => 'Double reverse blocked',
        ])->assertStatus(409);

        $this->postJson('/api/payments', [
            'invoice_id' => $invoiceId,
            'paid_at' => '2026-12-13',
            'amount' => 620,
            'method' => 'Cash',
        ])->assertStatus(201);

        $this->assertSame('Paid', Invoice::find($invoiceId)?->status);
    }

    public function test_user_management_and_expanded_role_policies(): void
    {
        $admin = User::factory()->create();
        Sanctum::actingAs($admin);

        $createUser = $this->postJson('/api/users', [
            'name' => 'Cashier User',
            'email' => 'cashier@example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $createUser->assertStatus(201)
            ->assertJsonPath('data.role', 'cashier');

        $cashierId = $createUser->json('data.id');

        $this->postJson('/api/login', [
            'email' => 'cashier@example.test',
            'password' => 'secret1234',
        ])->assertOk();

        // Admin cannot delete own account
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(403);

        // Cashier cannot manage users or delete customers
        $cashier = User::findOrFail($cashierId);
        Sanctum::actingAs($cashier);

        $this->getJson('/api/users')->assertStatus(403);
        $this->postJson('/api/customers', ['full_name' => 'Blocked'])->assertStatus(403);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/users/{$cashierId}")->assertOk();
    }

    public function test_public_appointment_booking_slots_and_lookup(): void
    {
        $service = Service::create([
            'name' => 'Engine Repair',
            'labor_hours' => 3.5,
            'base_price' => 2500,
            'description' => 'Fix engine issues and performance.',
            'is_active' => true,
        ]);

        $date = now()->addDays(2)->toDateString();

        $this->getJson('/api/public/services')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Engine Repair']);

        $this->getJson("/api/public/appointments/slots?date={$date}")
            ->assertOk()
            ->assertJsonPath('data.0.value', '08:00')
            ->assertJsonPath('data.0.available', true);

        $payload = [
            'service_id' => $service->id,
            'full_name' => 'Juan Dela Cruz',
            'phone' => '09171239999',
            'email' => 'juan@example.test',
            'vehicle_make' => 'Toyota',
            'vehicle_model' => 'Vios',
            'plate_no' => 'ABC-8888',
            'preferred_date' => $date,
            'time_slot' => '08:00',
            'notes' => 'Engine knocking sound',
            'payment_option' => 'downpayment',
            'payment_channel' => 'card',
            'cardholder_name' => 'Juan Dela Cruz',
            'card_number' => '4111 2222 3333 4444',
            'card_expiry' => '12/29',
            'card_cvv' => '123',
        ];

        $this->postJson('/api/public/appointments', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.service', 'Engine Repair');

        // Second customer can book multiple services in the second bay
        $oilService = Service::create([
            'name' => 'Oil Change',
            'labor_hours' => 1.0,
            'base_price' => 500,
            'is_active' => true,
        ]);

        $this->postJson('/api/public/appointments', array_merge($payload, [
            'service_id' => null,
            'service_ids' => [$service->id, $oilService->id],
            'full_name' => 'Maria Santos',
            'phone' => '09180001111',
            'email' => 'maria@example.test',
            'plate_no' => 'DEF-7777',
        ]))->assertStatus(201)
            ->assertJsonPath('data.labor_total', '3000.00');

        // Third booking in same slot is rejected (capacity 2)
        $this->postJson('/api/public/appointments', array_merge($payload, [
            'full_name' => 'Pedro Reyes',
            'phone' => '09190002222',
            'email' => 'pedro@example.test',
            'plate_no' => 'GHI-6666',
        ]))->assertStatus(422);

        $this->getJson('/api/public/appointments?plate_no=ABC-8888&phone=09171239999')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.service', 'Engine Repair');
    }

    public function test_demo_seeder_and_reports_endpoints(): void
    {
        $this->seed(CarRepairDemoSeeder::class);

        $admin = User::where('email', 'admin@carrepair.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $this->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonStructure(['customers', 'open_repairs', 'completed_repairs', 'sales_total', 'low_stock']);

        $this->getJson('/api/reports/sales')->assertOk()->assertJsonStructure(['payments', 'invoices', 'records']);
        $this->getJson('/api/reports/repairs')->assertOk();
        $this->getJson('/api/reports/inventory')->assertOk()->assertJsonStructure(['low_stock', 'total_parts']);

        // Employees endpoint contains workshop staff only (Admin User stays in User Accounts)
        $employees = collect($this->getJson('/api/employees')->assertOk()->json('data'));
        $this->assertNull($employees->firstWhere('email', 'admin@carrepair.local'));
        $this->assertCount(10, $employees);
    }

    public function test_public_booking_without_phone_and_admin_email_confirmation(): void
    {
        $service = Service::create([
            'name' => 'Oil Change',
            'labor_hours' => 1.0,
            'base_price' => 500,
            'is_active' => true,
        ]);

        $date = now()->addDays(2)->toDateString();

        // Book with email only (no phone number) + QR downpayment
        $bookingResponse = $this->postJson('/api/public/appointments', [
            'service_ids' => [$service->id],
            'full_name' => 'Carlo Mendoza',
            'email' => 'carlo@gmail.com',
            'vehicle_make' => 'Honda',
            'vehicle_model' => 'Civic',
            'plate_no' => 'XYZ-9911',
            'preferred_date' => $date,
            'time_slot' => '09:30',
            'notes' => 'Synthetic oil please',
            'payment_option' => 'downpayment',
            'payment_channel' => 'qr',
            'qr_wallet' => 'GCash',
            'qr_reference_no' => '901234567',
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'Pending');

        $orderId = $bookingResponse->json('data.id');
        $customer = Customer::where('email', 'carlo@gmail.com')->firstOrFail();
        $this->assertNull($customer->phone);

        // Customer can look up by plate_no and email
        $this->getJson('/api/public/appointments?plate_no=XYZ-9911&email=carlo@gmail.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId);

        // Mechanic cannot confirm appointments
        $mechanicUser = User::factory()->create(['role' => 'mechanic', 'is_active' => true]);
        Sanctum::actingAs($mechanicUser);
        $this->postJson("/api/repair-orders/{$orderId}/confirm")->assertStatus(403);

        // Admin can view appointments_only list and confirm with Gmail/SMTP mail driver
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $emp = Employee::create([
            'full_name' => 'Ramon Dela Cruz',
            'email' => 'ramon@example.test',
            'position' => 'Senior Mechanic',
            'status' => 'Active',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/repair-orders?appointments_only=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.customer.email', 'carlo@gmail.com')
            ->assertJsonPath('data.0.services.0.name', 'Oil Change');

        Mail::fake();
        config(['mail.default' => 'smtp']);

        $this->postJson("/api/repair-orders/{$orderId}/confirm", [
            'mechanic_id' => $emp->id,
            'email_message' => 'See you at Bay 1!',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Confirmed')
            ->assertJsonPath('data.mechanic_id', $emp->id)
            ->assertJsonPath('data.email_status', 'sent')
            ->assertJsonPath('email.driver', 'smtp')
            ->assertJsonPath('email.recipient', 'carlo@gmail.com')
            ->assertJsonPath('email.status', 'sent');

        Mail::assertQueued(AppointmentConfirmedMail::class, function (AppointmentConfirmedMail $mail) use ($orderId) {
            return $mail->hasTo('carlo@gmail.com')
                && $mail->repairOrder->id === $orderId
                && $mail->customMessage === 'See you at Bay 1!';
        });
    }

    public function test_stock_adjustment_history_invoice_balance_and_locked_repair_totals(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($admin);

        // 1. Stock adjustment saves audit history
        $part = Part::create([
            'sku' => 'PAD-99',
            'name' => 'Ceramic Pads',
            'stock_qty' => 5,
            'reorder_level' => 2,
            'unit_cost' => 500,
            'unit_price' => 800,
        ]);

        $this->postJson("/api/parts/{$part->id}/stock-adjustment", [
            'change' => 4,
            'reason' => 'Supplier restock',
        ])->assertOk()
            ->assertJsonPath('data.stock_qty', 9)
            ->assertJsonPath('adjustment.previous_qty', 5)
            ->assertJsonPath('adjustment.new_qty', 9)
            ->assertJsonPath('adjustment.reason', 'Supplier restock');

        $this->getJson("/api/parts/{$part->id}/stock-adjustments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.adjusted_by', $admin->id)
            ->assertJsonPath('data.0.reason', 'Supplier restock');

        // 2. Manual labor_total / parts_total cannot override repair order calculations
        $customer = Customer::create(['full_name' => 'Audit Customer']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'plate_no' => 'AUD-100',
            'make' => 'Toyota',
            'model' => 'Vios',
        ]);
        $service = Service::create([
            'name' => 'Brake Service',
            'labor_hours' => 1.5,
            'base_price' => 1200,
        ]);

        $orderRes = $this->postJson('/api/repair-orders', [
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'In Progress',
            'labor_total' => 99999,
            'parts_total' => 88888,
            'services' => [['service_id' => $service->id]],
        ])->assertStatus(201);

        $orderId = $orderRes->json('data.id');
        $this->assertSame('1200.00', $orderRes->json('data.labor_total'));
        $this->assertSame('0.00', $orderRes->json('data.parts_total'));

        $this->putJson("/api/repair-orders/{$orderId}", [
            'labor_total' => 1,
            'parts_total' => 2,
        ])->assertOk()
            ->assertJsonPath('data.labor_total', '1200.00')
            ->assertJsonPath('data.parts_total', '0.00');

        // 3. Invoice exposes net_paid and balance_due dynamically
        $invoiceRes = $this->postJson('/api/invoices', [
            'repair_order_id' => $orderId,
            'issued_at' => '2026-12-16',
            'tax' => 0,
            'status' => 'Unpaid',
        ])->assertStatus(201)
            ->assertJsonPath('data.net_paid', 0)
            ->assertJsonPath('data.balance_due', 1200);

        $invoiceId = $invoiceRes->json('data.id');

        $this->postJson('/api/payments', [
            'invoice_id' => $invoiceId,
            'paid_at' => '2026-12-16',
            'amount' => 450,
            'method' => 'Cash',
        ])->assertStatus(201);

        $this->getJson("/api/invoices/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('net_paid', 450)
            ->assertJsonPath('balance_due', 750);
    }

    public function test_booking_email_cancel_reschedule_pickup_email_and_filters(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);

        $service = Service::create([
            'name' => 'General Maintenance',
            'labor_hours' => 1.5,
            'base_price' => 1000,
            'is_active' => true,
        ]);

        $date = now()->addDays(3)->toDateString();
        $nextDate = now()->addDays(4)->toDateString();

        // 1. Booking sends initial "Booking Received" email
        $bookingRes = $this->postJson('/api/public/appointments', [
            'service_ids' => [$service->id],
            'full_name' => 'Liza Soberano',
            'email' => 'liza@example.test',
            'vehicle_make' => 'Honda',
            'vehicle_model' => 'City',
            'plate_no' => 'LZA-2026',
            'preferred_date' => $date,
            'time_slot' => '08:00',
            'payment_option' => 'downpayment',
            'payment_channel' => 'card',
            'cardholder_name' => 'Liza Soberano',
            'card_number' => '5200 1111 2222 3333',
            'card_expiry' => '11/29',
            'card_cvv' => '456',
        ])->assertStatus(201)
            ->assertJsonPath('email.status', 'sent')
            ->assertJsonPath('payment_email.status', 'not_sent');

        Mail::assertQueued(AppointmentBookedMail::class, function (AppointmentBookedMail $mail) {
            return $mail->hasTo('liza@example.test');
        });
        Mail::assertNotSent(PaymentReceiptMail::class);

        $orderId = $bookingRes->json('data.id');

        // 2. Customer can reschedule and cancel while Pending (with matching plate + email)
        $this->patchJson("/api/public/appointments/{$orderId}/reschedule", [
            'plate_no' => 'WRONG-00',
            'email' => 'liza@example.test',
            'preferred_date' => $nextDate,
            'time_slot' => '11:00',
        ])->assertStatus(404);

        $this->patchJson("/api/public/appointments/{$orderId}/reschedule", [
            'plate_no' => 'LZA-2026',
            'email' => 'liza@example.test',
            'preferred_date' => $nextDate,
            'time_slot' => '11:00',
        ])->assertOk();

        // Book a second order to test cancel + status/mine filters
        $secondBooking = $this->postJson('/api/public/appointments', [
            'service_ids' => [$service->id],
            'full_name' => 'Liza Soberano',
            'email' => 'liza@example.test',
            'vehicle_make' => 'Honda',
            'vehicle_model' => 'Civic',
            'plate_no' => 'LZA-2027',
            'preferred_date' => $nextDate,
            'time_slot' => '13:30',
            'payment_option' => 'downpayment',
            'payment_channel' => 'qr',
            'qr_wallet' => 'Maya',
            'qr_reference_no' => 'MYA889900',
        ])->assertStatus(201);
        $secondId = $secondBooking->json('data.id');

        $this->postJson("/api/public/appointments/{$secondId}/cancel", [
            'plate_no' => 'LZA-2027',
            'email' => 'liza@example.test',
            'reason' => 'Change of plans',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Cancelled');

        // 3. Confirming first order blocks online cancel (409), and Ready for Pickup sends email
        $mechanicUser = User::factory()->create(['role' => 'mechanic', 'is_active' => true]);
        $mechanic = Employee::create([
            'user_id' => $mechanicUser->id,
            'full_name' => 'Mechanic One',
            'email' => 'mech1@example.test',
            'position' => 'Mechanic',
            'status' => 'Active',
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $this->postJson("/api/repair-orders/{$orderId}/confirm", [
            'mechanic_id' => $mechanic->id,
        ])->assertOk();

        $this->postJson("/api/public/appointments/{$orderId}/cancel", [
            'plate_no' => 'LZA-2026',
            'email' => 'liza@example.test',
        ])->assertStatus(409);

        $this->patchJson("/api/repair-orders/{$orderId}/status", [
            'status' => 'Ready for Pickup',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Ready for Pickup')
            ->assertJsonPath('email.status', 'sent');

        Mail::assertQueued(RepairStatusUpdatedMail::class, function (RepairStatusUpdatedMail $mail) use ($orderId) {
            return $mail->hasTo('liza@example.test') && $mail->repairOrder->id === $orderId;
        });

        // 4. Status and ?mine=1 filtering for mechanics
        Sanctum::actingAs($mechanicUser);
        $this->getJson('/api/repair-orders?mine=1&status=Ready%20for%20Pickup')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId);

        $this->getJson('/api/repair-orders?mine=1&status=Cancelled')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_reports_analytics_endpoint_returns_trend_services_and_mechanics(): void
    {
        $this->seed(CarRepairDemoSeeder::class);

        $admin = User::where('email', 'admin@carrepair.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $from = now()->subDays(5)->toDateString();
        $to = now()->toDateString();

        $res = $this->getJson("/api/reports/analytics?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonStructure([
                'from',
                'to',
                'total_revenue',
                'revenue_trend' => [['date', 'label', 'revenue', 'payments_count']],
                'top_services' => [['id', 'name', 'count', 'revenue', 'hours']],
                'mechanic_productivity' => [['id', 'name', 'position', 'completed_jobs', 'active_jobs', 'total_jobs', 'completed_revenue']],
            ]);

        $this->assertEquals(1064.0, (float) $res->json('total_revenue'));
        $this->assertNotEmpty($res->json('top_services'));
        $this->assertSame('Ramon Dela Cruz', $res->json('mechanic_productivity.0.name'));
        $this->assertSame(1, $res->json('mechanic_productivity.0.completed_jobs'));
        $this->assertSame(1, $res->json('mechanic_productivity.0.active_jobs'));
    }

    public function test_sales_and_analytics_reports_restricted_by_role_and_queue_status(): void
    {
        $mechanic = User::factory()->create(['role' => 'mechanic', 'is_active' => true]);
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);

        Sanctum::actingAs($mechanic);
        $this->getJson('/api/reports/sales')->assertStatus(403);
        $this->getJson('/api/reports/analytics')->assertStatus(403);
        $this->getJson('/api/reports/repairs')->assertOk();
        $this->getJson('/api/reports/inventory')->assertOk();

        Sanctum::actingAs($cashier);
        $this->getJson('/api/reports/sales')->assertOk();
        $this->getJson('/api/reports/analytics')->assertOk();

        // When queue driver is database, mailables return 'queued' status
        Mail::fake();
        config(['mail.default' => 'smtp', 'queue.default' => 'database']);

        $customer = Customer::create(['full_name' => 'Queue Test', 'email' => 'queue@example.test']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'plate_no' => 'QUE-111',
            'make' => 'Toyota',
            'model' => 'Vios',
        ]);
        $order = RepairOrder::create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'Pending',
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $this->postJson("/api/repair-orders/{$order->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.email_status', 'queued')
            ->assertJsonPath('email.status', 'queued');

        Mail::assertQueued(AppointmentConfirmedMail::class);
    }

    public function test_invoices_and_payments_summary_status_filter_and_smart_search(): void
    {
        $this->seed(CarRepairDemoSeeder::class);

        $admin = User::where('email', 'admin@carrepair.local')->firstOrFail();
        Sanctum::actingAs($admin);

        // Seeded order1 (Miguel Santos, ABC-1234) does not have an invoice yet; create a partial invoice
        $openOrder = RepairOrder::where('status', 'In Progress')->firstOrFail();
        $partialInvoiceRes = $this->postJson('/api/invoices', [
            'repair_order_id' => $openOrder->id,
            'issued_at' => '2026-12-16',
            'tax' => 0,
            'status' => 'Unpaid',
        ])->assertStatus(201);

        $partialInvoiceId = $partialInvoiceRes->json('data.id');

        $payRes = $this->postJson('/api/payments', [
            'invoice_id' => $partialInvoiceId,
            'paid_at' => '2026-12-16',
            'amount' => 1000,
            'method' => 'Cash',
        ])->assertStatus(201);

        $payId = $payRes->json('data.id');

        // Summary across seeded Paid invoice (1064) + partial invoice (2950 total, 1000 paid, 1950 balance)
        $invList = $this->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonStructure(['data', 'summary' => ['total_billed', 'net_collected', 'outstanding_balance', 'unpaid_partial_count']]);

        $this->assertEquals(4014.0, (float) $invList->json('summary.total_billed'));
        $this->assertEquals(2064.0, (float) $invList->json('summary.net_collected'));
        $this->assertEquals(1950.0, (float) $invList->json('summary.outstanding_balance'));
        $this->assertSame(1, $invList->json('summary.unpaid_partial_count'));

        // Status filter & smart search by customer name, plate number, and INV code
        $this->getJson('/api/invoices?status=Partially%20Paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $partialInvoiceId);

        $this->getJson('/api/invoices?status=Partial')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $partialInvoiceId);

        $this->getJson('/api/invoices?search=Miguel')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $partialInvoiceId);

        $this->getJson('/api/invoices?search=ABC-1234')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $partialInvoiceId);

        $invCode = 'INV-'.str_pad((string) $partialInvoiceId, 4, '0', STR_PAD_LEFT);
        $this->getJson("/api/invoices?search={$invCode}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $partialInvoiceId);

        // Payments smart search & Recorded/Reversed status filter
        $this->postJson("/api/payments/{$payId}/reverse", ['reason' => 'Test reversal'])->assertOk();

        $this->getJson('/api/payments?status=Reversed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $payId);

        $this->getJson('/api/payments?status=Recorded')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/payments?search=Angela')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_invoice_show_includes_mechanic_and_emails_receipt(): void
    {
        $this->seed(CarRepairDemoSeeder::class);

        $invoice = Invoice::firstOrFail();
        $mechanic = User::where('role', 'mechanic')->firstOrFail();

        // Mechanic cannot email receipts
        Sanctum::actingAs($mechanic);
        $this->postJson("/api/invoices/{$invoice->id}/email")->assertStatus(403);

        // Admin can view mechanic on invoice and email receipt
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);

        $this->getJson("/api/invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('repair_order.mechanic.full_name', 'Ramon Dela Cruz');

        Mail::fake();
        config(['mail.default' => 'smtp', 'queue.default' => 'database']);

        $this->postJson("/api/invoices/{$invoice->id}/email")
            ->assertOk()
            ->assertJsonPath('email.status', 'queued')
            ->assertJsonPath('email.recipient', 'angela.reyes@example.test');

        Mail::assertQueued(InvoiceReceiptMail::class, function (InvoiceReceiptMail $mail) use ($invoice) {
            return $mail->hasTo('angela.reyes@example.test') && $mail->invoice->id === $invoice->id;
        });
    }

    public function test_cancelling_repair_order_restores_part_stock_and_blocks_invoicing(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $customer = Customer::create(['full_name' => 'Cancel Test', 'email' => 'cancel@example.test']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'plate_no' => 'CAN-777',
            'make' => 'Honda',
            'model' => 'City',
        ]);
        $part = Part::create([
            'sku' => 'BELT-01',
            'name' => 'Drive Belt',
            'stock_qty' => 10,
            'reorder_level' => 2,
            'unit_cost' => 400,
            'unit_price' => 650,
        ]);

        $orderRes = $this->postJson('/api/repair-orders', [
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'Pending',
            'parts' => [['part_id' => $part->id, 'quantity' => 3]],
        ])->assertStatus(201);

        $orderId = $orderRes->json('data.id');
        $this->assertSame(7, $part->fresh()->stock_qty);

        // Changing status to Confirmed via /status sends confirmation email and sets confirmed_at
        Mail::fake();
        config(['mail.default' => 'smtp', 'queue.default' => 'sync']);

        $this->patchJson("/api/repair-orders/{$orderId}/status", ['status' => 'Confirmed'])
            ->assertOk()
            ->assertJsonPath('email.status', 'sent');

        $this->assertNotNull(RepairOrder::find($orderId)?->confirmed_at);
        Mail::assertQueued(AppointmentConfirmedMail::class);

        // Cancelling restores attached stock and prevents invoicing
        $this->patchJson("/api/repair-orders/{$orderId}/status", ['status' => 'Cancelled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Cancelled')
            ->assertJsonPath('data.parts_total', '0.00');

        $this->assertSame(10, $part->fresh()->stock_qty);
        $this->assertDatabaseHas('stock_adjustments', [
            'part_id' => $part->id,
            'change' => 3,
            'previous_qty' => 7,
            'new_qty' => 10,
        ]);

        $this->postJson('/api/invoices', [
            'repair_order_id' => $orderId,
            'issued_at' => '2026-12-16',
            'tax' => 0,
            'status' => 'Unpaid',
        ])->assertStatus(422);
    }

    public function test_public_mechanics_lists_ten_seeded_mechanics_and_shows_availability(): void
    {
        $this->seed(\Database\Seeders\CarRepairDemoSeeder::class);

        $targetDate = now()->addDays(2)->toDateString();
        $mechanicsRes = $this->getJson("/api/public/mechanics?date={$targetDate}&time_slot=09:30")->assertOk();
        $mechanics = $mechanicsRes->json('data');

        $this->assertCount(10, $mechanics);

        $chosen = collect($mechanics)->firstWhere('full_name', 'Marco Villanueva');
        $this->assertNotNull($chosen);
        $this->assertSame('Engine Repair Mechanic', $chosen['position']);
        $this->assertTrue($chosen['available']);
        $this->assertSame('Available', $chosen['availability_label']);

        // Mark one mechanic Inactive to verify Not Available display
        $inactiveMech = collect($mechanics)->firstWhere('full_name', 'Bryan Reyes');
        Employee::whereKey($inactiveMech['id'])->update(['status' => 'Inactive']);

        $service = Service::firstOrFail();

        $bookRes = $this->postJson('/api/public/appointments', [
            'service_ids' => [$service->id],
            'full_name' => 'Test Mechanic Picker',
            'email' => 'picker@example.test',
            'vehicle_make' => 'Honda',
            'vehicle_model' => 'Civic',
            'plate_no' => 'MCH-600',
            'preferred_date' => $targetDate,
            'time_slot' => '09:30',
            'mechanic_id' => $chosen['id'],
            'payment_option' => 'downpayment',
            'payment_channel' => 'card',
            'cardholder_name' => 'Test Mechanic Picker',
            'card_number' => '4242 4242 4242 4242',
            'card_expiry' => '10/29',
            'card_cvv' => '321',
        ])->assertStatus(201);

        $bookRes->assertJsonPath('data.mechanic', 'Marco Villanueva');

        $orderId = $bookRes->json('data.id');
        $this->assertSame($chosen['id'], RepairOrder::find($orderId)?->mechanic_id);

        // Now Marco Villanueva is booked on that slot and Bryan Reyes is Inactive -> both Not Available
        $afterRes = $this->getJson("/api/public/mechanics?date={$targetDate}&time_slot=09:30")->assertOk();
        $afterList = collect($afterRes->json('data'));
        $marcoAfter = $afterList->firstWhere('id', $chosen['id']);
        $bryanAfter = $afterList->firstWhere('id', $inactiveMech['id']);

        $this->assertFalse($marcoAfter['available']);
        $this->assertSame('Not Available (Booked)', $marcoAfter['availability_label']);
        $this->assertFalse($bryanAfter['available']);
        $this->assertSame('Not Available (Inactive)', $bryanAfter['availability_label']);

        // Seeded today In Progress order (order1 -> Ramon Dela Cruz) makes him Not Available (In Progress) for today's slots
        $todayDate = now()->toDateString();
        $todayList = collect($this->getJson("/api/public/mechanics?date={$todayDate}&time_slot=11:00")->assertOk()->json('data'));
        $ramonToday = $todayList->firstWhere('full_name', 'Ramon Dela Cruz');
        $this->assertFalse($ramonToday['available']);
        $this->assertSame('Not Available (In Progress)', $ramonToday['availability_label']);

        // Booking the already booked mechanic in the same slot is rejected with 422
        $this->postJson('/api/public/appointments', [
            'service_ids' => [$service->id],
            'full_name' => 'Second Customer',
            'email' => 'second@example.test',
            'vehicle_make' => 'Toyota',
            'vehicle_model' => 'Vios',
            'plate_no' => 'MCH-601',
            'preferred_date' => $targetDate,
            'time_slot' => '09:30',
            'mechanic_id' => $chosen['id'],
            'payment_option' => 'downpayment',
            'payment_channel' => 'qr',
            'qr_wallet' => 'GCash',
            'qr_reference_no' => 'GCASH123456',
        ])->assertStatus(422);

        // Staff /employees/mechanics excludes Admin User and reports the same availability list
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);
        $staffMechs = collect($this->getJson("/api/employees/mechanics?date={$todayDate}&time_slot=11:00")->assertOk()->json('data'));
        $this->assertCount(10, $staffMechs);
        $this->assertNull($staffMechs->firstWhere('full_name', 'Admin User'));
        $this->assertSame('Not Available (In Progress)', $staffMechs->firstWhere('full_name', 'Ramon Dela Cruz')['availability_label']);

        $this->getJson('/api/public/appointments?plate_no=MCH-600&email=picker@example.test')
            ->assertOk()
            ->assertJsonPath('data.0.mechanic', 'Marco Villanueva');
    }

    public function test_confirm_repair_order_can_record_partial_payment_and_mark_invoice_partially_paid(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $customer = Customer::create(['full_name' => 'Partial Confirm', 'email' => 'partial@example.test']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id,
            'plate_no' => 'PRT-500',
            'make' => 'Toyota',
            'model' => 'Vios',
        ]);
        $service = Service::create([
            'name' => 'General Maintenance',
            'labor_hours' => 1.5,
            'base_price' => 1000,
            'is_active' => true,
        ]);

        $orderRes = $this->postJson('/api/repair-orders', [
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'Pending',
            'services' => [['service_id' => $service->id]],
        ])->assertStatus(201);

        $orderId = $orderRes->json('data.id');

        Mail::fake();
        config(['mail.default' => 'smtp', 'queue.default' => 'sync']);

        $confirmRes = $this->postJson("/api/repair-orders/{$orderId}/confirm", [
            'email_message' => 'Confirmed with partial deposit.',
            'payment_amount' => 400,
            'payment_method' => 'GCash',
            'payment_reference_no' => 'GC-9988',
        ])->assertOk();

        $confirmRes->assertJsonPath('data.status', 'Confirmed')
            ->assertJsonPath('data.invoice.status', 'Partially Paid')
            ->assertJsonPath('data.invoice.net_paid', 400)
            ->assertJsonPath('data.invoice.balance_due', 600)
            ->assertJsonPath('email.status', 'sent');

        Mail::assertQueued(AppointmentConfirmedMail::class);
    }

    public function test_vehicle_show_returns_detailed_repair_history(): void
    {
        $this->seed(\Database\Seeders\CarRepairDemoSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);

        $vehicle = Vehicle::where('plate_no', 'DEF-5678')->firstOrFail();

        $this->getJson("/api/vehicles/{$vehicle->id}")
            ->assertOk()
            ->assertJsonPath('plate_no', 'DEF-5678')
            ->assertJsonPath('customer.full_name', 'Angela Reyes')
            ->assertJsonPath('repair_orders.0.mechanic.full_name', 'Ramon Dela Cruz')
            ->assertJsonPath('repair_orders.0.services.0.name', 'Oil Change')
            ->assertJsonPath('repair_orders.0.invoice.status', 'Paid');
    }

    public function test_authenticated_user_can_change_password(): void
    {
        $user = User::factory()->create([
            'email' => 'changepw@example.test',
            'password' => bcrypt('oldpassword1'),
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        // Wrong current password rejected
        $this->postJson('/api/change-password', [
            'current_password' => 'wrongpass',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertStatus(422);

        // Valid change updates password and allows new login
        $this->postJson('/api/change-password', [
            'current_password' => 'oldpassword1',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertOk();

        $this->postJson('/api/login', [
            'email' => 'changepw@example.test',
            'password' => 'newpassword1',
        ])->assertOk()->assertJsonStructure(['token', 'user']);
    }

    public function test_public_booking_requires_card_or_qr_downpayment_masks_card_and_syncs_invoice_totals(): void
    {
        $service = Service::create([
            'name' => 'Brake Repair',
            'labor_hours' => 2.0,
            'base_price' => 1200,
            'is_active' => true,
        ]);
        $part = Part::create([
            'sku' => 'BRK-900',
            'name' => 'Front Brake Pads',
            'stock_qty' => 6,
            'reorder_level' => 2,
            'unit_cost' => 1100,
            'unit_price' => 1750,
        ]);

        $date = now()->addDays(2)->toDateString();

        $basePayload = [
            'service_ids' => [$service->id],
            'full_name' => 'Elena Cruz',
            'email' => 'elena@example.test',
            'vehicle_make' => 'Toyota',
            'vehicle_model' => 'Vios',
            'plate_no' => 'DPY-100',
            'preferred_date' => $date,
            'time_slot' => '15:00',
        ];

        // 1. Missing online downpayment is rejected
        $this->postJson('/api/public/appointments', $basePayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_option', 'payment_channel']);

        // 2. Expired or malformed card is rejected
        $this->postJson('/api/public/appointments', array_merge($basePayload, [
            'payment_option' => 'downpayment',
            'payment_channel' => 'card',
            'cardholder_name' => 'Elena Cruz',
            'card_number' => '41112222',
            'card_expiry' => '01/20',
            'card_cvv' => '99',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['card_number', 'card_expiry', 'card_cvv']);

        // 3. Valid 50% card downpayment creates Partially Paid invoice & masked reference (never stores full PAN/CVV)
        $rawPan = '4532987654328899';
        $cardRes = $this->postJson('/api/public/appointments', array_merge($basePayload, [
            'payment_option' => 'downpayment',
            'payment_channel' => 'card',
            'cardholder_name' => 'Elena Cruz',
            'card_number' => '4532 9876 5432 8899',
            'card_expiry' => '12/29',
            'card_cvv' => '789',
        ]))->assertStatus(201);

        $cardRes->assertJsonPath('data.payment.amount_paid', 600)
            ->assertJsonPath('data.payment.balance_due', 600)
            ->assertJsonPath('data.payment.method', 'Card')
            ->assertJsonPath('data.payment.invoice_status', 'Partially Paid');

        $referenceNo = (string) $cardRes->json('data.payment.reference_no');
        $this->assertStringStartsWith('DEMO-VISA-8899-', $referenceNo);
        $this->assertStringNotContainsString($rawPan, $referenceNo);

        // 4. QR code full payment booking records 100% Paid invoice and shows in lookup
        $qrRes = $this->postJson('/api/public/appointments', array_merge($basePayload, [
            'full_name' => 'Rico Blanco',
            'email' => 'rico@example.test',
            'plate_no' => 'DPY-200',
            'payment_option' => 'full',
            'payment_channel' => 'qr',
            'qr_wallet' => 'GCash',
            'qr_reference_no' => '9988776655',
        ]))->assertStatus(201)
            ->assertJsonPath('data.payment.amount_paid', 1200)
            ->assertJsonPath('data.payment.balance_due', 0)
            ->assertJsonPath('data.payment.method', 'GCash')
            ->assertJsonPath('data.payment.reference_no', 'QR-GCASH-9988776655')
            ->assertJsonPath('data.payment.invoice_status', 'Paid');

        $qrOrderId = $qrRes->json('data.id');

        $this->getJson('/api/public/appointments?plate_no=DPY-200&email=rico@example.test')
            ->assertOk()
            ->assertJsonPath('data.0.amount_paid', 1200)
            ->assertJsonPath('data.0.balance_due', 0)
            ->assertJsonPath('data.0.invoice_status', 'Paid');

        // 5. Adding spare parts at workshop recalculates existing invoice subtotal/total and updates balance
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $this->putJson("/api/repair-orders/{$qrOrderId}", [
            'services' => [['service_id' => $service->id]],
            'parts' => [['part_id' => $part->id, 'quantity' => 1]],
        ])->assertOk();

        $updatedInvoice = RepairOrder::findOrFail($qrOrderId)->invoice()->firstOrFail();
        $this->assertSame('2950.00', (string) $updatedInvoice->total);
        $this->assertSame('Partially Paid', $updatedInvoice->status);
        $this->assertEquals(1750.0, $updatedInvoice->balance_due);
    }

    public function test_username_login_remember_me_password_reset_and_strict_role_access(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'name' => 'Admin Boss',
            'email' => 'boss.admin@carrepair.local',
            'password' => Hash::make('AdminPass123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'name' => 'Reception Desk',
            'email' => 'frontdesk@carrepair.local',
            'password' => Hash::make('StaffPass123'),
            'role' => 'staff',
            'is_active' => true,
        ]);

        $mechOneUser = User::factory()->create([
            'name' => 'Ramon Tech',
            'email' => 'ramon.tech@carrepair.local',
            'password' => Hash::make('MechPass123'),
            'role' => 'mechanic',
            'is_active' => true,
        ]);
        $mechOneEmp = Employee::create([
            'user_id' => $mechOneUser->id,
            'full_name' => 'Ramon Tech',
            'email' => 'ramon.tech@carrepair.local',
            'position' => 'Engine Repair Mechanic',
            'status' => 'Active',
        ]);

        $mechTwoEmp = Employee::create([
            'full_name' => 'Other Tech',
            'email' => 'other.tech@carrepair.local',
            'position' => 'Brake Repair Mechanic',
            'status' => 'Active',
        ]);

        // 1. Login via username (email prefix) + remember=true returns role-specific redirect
        $adminLogin = $this->postJson('/api/login', [
            'login' => 'boss.admin',
            'password' => 'AdminPass123',
            'remember' => true,
        ])->assertOk()
            ->assertJsonPath('redirect_to', '/admin/dashboard')
            ->assertJsonPath('remember', true);

        $this->assertNotEmpty($adminLogin->json('token'));

        // Login via account display name for mechanic
        $this->postJson('/api/login', [
            'login' => 'Ramon Tech',
            'password' => 'MechPass123',
            'remember' => false,
        ])->assertOk()
            ->assertJsonPath('redirect_to', '/mechanic/dashboard')
            ->assertJsonPath('remember', false);

        // Login for staff returns /staff/dashboard
        $this->postJson('/api/login', [
            'login' => 'frontdesk',
            'password' => 'StaffPass123',
        ])->assertOk()
            ->assertJsonPath('redirect_to', '/staff/dashboard');

        // 2. Forgot password + 6-digit code reset updates password in database
        $capturedCode = null;
        $this->postJson('/api/forgot-password', [
            'email' => 'frontdesk@carrepair.local',
        ])->assertOk();

        Mail::assertSent(PasswordResetCodeMail::class, function (PasswordResetCodeMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->code;

            return $mail->hasTo('frontdesk@carrepair.local') && strlen($mail->code) === 6;
        });

        $this->assertNotNull($capturedCode);

        $this->postJson('/api/reset-password', [
            'email' => 'frontdesk@carrepair.local',
            'code' => $capturedCode,
            'password' => 'NewStaffPass99',
            'password_confirmation' => 'NewStaffPass99',
        ])->assertOk();

        $this->postJson('/api/login', [
            'login' => 'frontdesk@carrepair.local',
            'password' => 'StaffPass123',
        ])->assertStatus(422);

        $this->postJson('/api/login', [
            'login' => 'frontdesk@carrepair.local',
            'password' => 'NewStaffPass99',
        ])->assertOk();

        // 3. Staff / Receptionist permissions: can register customers, vehicles, and repair orders, but blocked from admin-only modules
        Sanctum::actingAs($staff);
        $partForInventoryView = Part::firstOrFail();
        $this->getJson('/api/parts')->assertOk();

        $custRes = $this->postJson('/api/customers', [
            'full_name' => 'Walk-in Client',
            'phone' => '09171230000',
            'email' => 'walkin@example.test',
        ])->assertStatus(201);
        $custId = $custRes->json('data.id');

        $vehRes = $this->postJson('/api/vehicles', [
            'customer_id' => $custId,
            'plate_no' => 'WLK-101',
            'make' => 'Toyota',
            'model' => 'Vios',
        ])->assertStatus(201);
        $vehId = $vehRes->json('data.id');

        $assignedOrderRes = $this->postJson('/api/repair-orders', [
            'customer_id' => $custId,
            'vehicle_id' => $vehId,
            'mechanic_id' => $mechOneEmp->id,
            'status' => 'Diagnosing',
            'notes' => 'Customer reported rough idle',
        ])->assertStatus(201);
        $assignedOrderId = $assignedOrderRes->json('data.id');

        $otherOrderRes = $this->postJson('/api/repair-orders', [
            'customer_id' => $custId,
            'vehicle_id' => $vehId,
            'mechanic_id' => $mechTwoEmp->id,
            'status' => 'Pending',
        ])->assertStatus(201);
        $otherOrderId = $otherOrderRes->json('data.id');

        // Staff cannot access user accounts, create employees, modify service pricing, manage inventory stock, or view financial reports
        $this->getJson('/api/users')->assertStatus(403);
        $this->postJson('/api/employees', [
            'full_name' => 'Unauthorized Hire',
            'email' => 'unauth@example.test',
            'position' => 'Mechanic',
            'status' => 'Active',
        ])->assertStatus(403);
        $this->postJson('/api/services', [
            'name' => 'Unauthorized Pricing',
            'labor_hours' => 1,
            'base_price' => 999,
        ])->assertStatus(403);
        $this->postJson('/api/parts', [
            'sku' => 'NOPE-1',
            'name' => 'Blocked Part',
            'stock_qty' => 5,
            'reorder_level' => 2,
            'unit_cost' => 10,
            'unit_price' => 20,
        ])->assertStatus(403);
        $this->getJson('/api/reports/sales')->assertStatus(403);
        $this->getJson('/api/reports/analytics')->assertStatus(403);
        $this->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('sales_total', null);

        // 4. Mechanic permissions: strictly scoped to assigned orders, can update status & inspection notes, blocked from other modules
        Sanctum::actingAs($mechOneUser);

        $this->getJson('/api/parts')->assertOk();
        $this->postJson('/api/parts/'.$partForInventoryView->id.'/stock-adjustment', [
            'change' => -1,
            'reason' => 'Mechanic cannot adjust shop inventory',
        ])->assertStatus(403);

        $mechList = $this->getJson('/api/repair-orders')->assertOk();
        $this->assertCount(1, $mechList->json('data'));
        $this->assertSame($assignedOrderId, $mechList->json('data.0.id'));

        $this->getJson("/api/repair-orders/{$otherOrderId}")->assertStatus(403);
        $this->patchJson("/api/repair-orders/{$otherOrderId}/status", ['status' => 'In Progress'])->assertStatus(403);

        // Mechanic can update diagnosis, repair notes, and status on assigned order (cannot hijack mechanic_id)
        $this->putJson("/api/repair-orders/{$assignedOrderId}", [
            'mechanic_id' => $mechTwoEmp->id,
            'status' => 'In Progress',
            'diagnosis' => 'Dirty throttle body and worn spark plugs',
            'notes' => 'Cleaned throttle body; completing road test',
        ])->assertOk()
            ->assertJsonPath('data.status', 'In Progress')
            ->assertJsonPath('data.diagnosis', 'Dirty throttle body and worn spark plugs')
            ->assertJsonPath('data.mechanic_id', $mechOneEmp->id);

        // Mechanic blocked from customers, employees, invoices, payments, and users endpoints
        $this->getJson('/api/users')->assertStatus(403);
        $this->getJson('/api/employees')->assertStatus(403);
        $this->getJson('/api/customers')->assertStatus(403);
        $this->getJson('/api/vehicles')->assertStatus(403);
        $this->getJson('/api/invoices')->assertStatus(403);
        $this->getJson('/api/payments')->assertStatus(403);

        // Admin retains full access including dashboard sales_total
        Sanctum::actingAs($admin);
        $this->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('role_scope', 'admin');
    }

    public function test_role_specific_dashboards_notifications_checkin_inspection_and_settings(): void
    {
        $this->seed(CarRepairDemoSeeder::class);

        $admin = User::where('email', 'admin@carrepair.local')->firstOrFail();
        $mechanicUser = User::where('email', 'ramon@carrepair.local')->firstOrFail();
        $staff = User::factory()->create([
            'name' => 'Front Desk Staff',
            'email' => 'desk.staff@carrepair.local',
            'role' => 'staff',
            'is_active' => true,
        ]);

        // 1. Admin Dashboard (all overview KPIs, monthly revenue, inventory alerts, staff availability) + Settings + Notifications
        $pendingAccount = User::factory()->create([
            'name' => 'Pending Account Request',
            'email' => 'pending.account@carrepair.local',
            'role' => 'staff',
            'is_active' => false,
            'registration_status' => 'pending',
        ]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('role_scope', 'admin')
            ->assertJsonStructure([
                'total_customers',
                'total_vehicles',
                'total_appointments',
                'total_walk_ins',
                'pending_repairs',
                'ongoing_repairs',
                'completed_repairs',
                'total_revenue',
                'monthly_revenue',
                'inventory_alerts',
                'staff_availability',
            ]);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('role', 'admin')
            ->assertJsonPath('data.0.id', 'account-request-'.$pendingAccount->id)
            ->assertJsonPath('data.0.category', 'Account Request')
            ->assertJsonStructure(['count', 'data']);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.allow_staff_inventory', false);

        // 2. Staff Dashboard, Check-In/Check-Out, Service History, Notifications, and Restricted Settings
        Sanctum::actingAs($staff);
        $this->getJson('/api/settings')->assertStatus(403);
        $this->putJson('/api/settings', ['workshop_name' => 'Hacked'])->assertStatus(403);

        $this->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('role_scope', 'staff')
            ->assertJsonPath('sales_total', null)
            ->assertJsonStructure([
                'todays_appointments_count',
                'todays_walk_ins_count',
                'pending_requests_count',
                'active_repairs_count',
                'vehicles_in_shop_count',
                'awaiting_pickup_count',
            ]);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('role', 'staff');
        $staffNotifications = collect($this->getJson('/api/notifications')->json('data'));
        $this->assertFalse($staffNotifications->contains('id', 'account-request-'.$pendingAccount->id));

        $customer = Customer::firstOrFail();
        $this->getJson("/api/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonStructure(['id', 'full_name', 'vehicles', 'repair_orders']);

        $order = RepairOrder::where('status', 'In Progress')->firstOrFail();
        $this->postJson("/api/repair-orders/{$order->id}/check-in")
            ->assertOk();
        $this->assertNotNull($order->fresh()->checked_in_at);

        // Staff cannot modify inventory by default
        $part = Part::firstOrFail();
        $this->postJson("/api/parts/{$part->id}/stock-adjustment", [
            'change' => 2,
            'reason' => 'Blocked until authorized',
        ])->assertStatus(403);

        // Admin explicitly authorizes staff inventory via System Settings -> now permitted
        Sanctum::actingAs($admin);
        $this->putJson('/api/settings', [
            'workshop_name' => 'Pitstop Auto Hub',
            'business_hours' => 'Mon–Sat · 8:00 AM – 5:30 PM',
            'contact_phone' => '0917-000-0001',
            'contact_email' => 'support@pitstopautohub.local',
            'address' => 'Digos City, Davao del Sur',
            'bay_slot_capacity' => 2,
            'downpayment_percent' => 50,
            'default_tax_rate' => 12,
            'allow_staff_payments' => true,
            'allow_staff_inventory' => true,
        ])->assertOk()
            ->assertJsonPath('data.allow_staff_inventory', true);

        Sanctum::actingAs($staff);
        $this->postJson("/api/parts/{$part->id}/stock-adjustment", [
            'change' => 2,
            'reason' => 'Authorized restock',
        ])->assertOk();

        // 3. Mechanic Dashboard, Inspection Fields, Data Privacy (no invoice/payment info), and Restrictions
        Sanctum::actingAs($mechanicUser);
        $this->getJson('/api/settings')->assertStatus(403);
        $this->postJson("/api/repair-orders/{$order->id}/check-in")->assertStatus(403);
        $this->postJson("/api/repair-orders/{$order->id}/check-out")->assertStatus(403);

        $this->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('role_scope', 'mechanic')
            ->assertJsonPath('sales_total', null)
            ->assertJsonStructure([
                'assigned_total',
                'pending_repairs',
                'ongoing_repairs',
                'completed_tasks',
                'todays_schedule',
                'priority_tasks',
                'active_queue',
            ]);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('role', 'mechanic');

        // Verify Mechanic never receives invoice/payment info on assigned repair orders
        $mechShow = $this->getJson("/api/repair-orders/{$order->id}")->assertOk();
        $this->assertArrayNotHasKey('invoice', $mechShow->json());

        // Mechanic saves vehicle inspection notes & recommended services
        $this->putJson("/api/repair-orders/{$order->id}", [
            'status' => 'Quality Check',
            'diagnosis' => 'Front rotor resurface needed',
            'vehicle_condition' => 'Brake fluid dark; tires 60% tread',
            'recommended_services' => 'Brake fluid flush',
            'notes' => 'Pads replaced and road tested',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Quality Check')
            ->assertJsonPath('data.vehicle_condition', 'Brake fluid dark; tires 60% tread')
            ->assertJsonPath('data.recommended_services', 'Brake fluid flush');

        // Staff checks out completed repair order
        Sanctum::actingAs($staff);
        $this->postJson("/api/repair-orders/{$order->id}/check-out")
            ->assertOk()
            ->assertJsonPath('data.status', 'Completed');
        $this->assertNotNull($order->fresh()->checked_out_at);
    }
}
