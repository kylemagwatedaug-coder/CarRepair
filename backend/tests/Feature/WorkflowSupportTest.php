<?php

namespace Tests\Feature;

use App\Mail\CustomerReminderMail;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairPhoto;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkshopSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkflowSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_view_signed_repair_photos_for_walk_in_by_plate_and_phone(): void
    {
        Storage::fake('local');
        $customer = Customer::create(['full_name' => 'Photo Customer', 'phone' => '09170001111']);
        $vehicle = Vehicle::create(['customer_id' => $customer->id, 'plate_no' => 'PHOTO-1', 'make' => 'Toyota', 'model' => 'Vios']);
        $order = RepairOrder::create(['customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'source' => 'Walk-in', 'status' => 'In Progress']);
        $path = "repair-photos/{$order->id}/inspection.png";
        Storage::disk('local')->put($path, 'fake-image-bytes');
        $photo = RepairPhoto::create(['repair_order_id' => $order->id, 'path' => $path, 'caption' => 'Brake inspection']);

        $response = $this->getJson('/api/public/appointments?plate_no=PHOTO-1&phone=09170001111')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source', 'Walk-in')
            ->assertJsonPath('data.0.photos.0.caption', 'Brake inspection');
        $photoUrl = $response->json('data.0.photos.0.url');
        $this->assertNotEmpty($photoUrl);
        $this->get($photoUrl)->assertOk()->assertSee('fake-image-bytes');
        $this->get("/api/public/repair-photos/{$photo->id}")->assertForbidden();
    }

    public function test_walk_in_registration_persists_order_and_returns_same_order_for_retry(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mechanicUser = User::factory()->withRole('mechanic')->create();
        $mechanic = Employee::create([
            'user_id' => $mechanicUser->id,
            'full_name' => 'Walk-in Mechanic',
            'email' => 'walkin-mechanic@example.test',
            'position' => 'Mechanic',
        ]);
        $service = Service::create(['name' => 'Brake Inspection', 'labor_hours' => 1.5, 'base_price' => 900, 'is_active' => true]);
        Sanctum::actingAs($admin);
        $payload = [
            'request_key' => 'ad9dbef5-3624-4df1-92d5-a310ca049412',
            'customer' => ['full_name' => 'Walk-in Customer', 'phone' => '09171234567'],
            'vehicle' => ['plate_no' => 'WALK-123', 'make' => 'Toyota', 'model' => 'Vios', 'vehicle_type' => 'Sedan', 'mileage' => 45000],
            'reported_problem' => 'Brake noise',
            'inspection' => 'Front pads worn',
            'service_ids' => [$service->id],
            'mechanic_id' => $mechanic->id,
            'estimated_completion_at' => now()->addHours(3)->toDateTimeString(),
        ];
        $response = $this->postJson('/api/repair-orders/walk-in', $payload)
            ->assertCreated()
            ->assertJsonPath('data.source', 'Walk-in')
            ->assertJsonPath('data.status', 'Diagnosing')
            ->assertJsonPath('data.customer.phone', '09171234567')
            ->assertJsonPath('data.vehicle.vehicle_type', 'Sedan')
            ->assertJsonPath('data.mechanic.id', $mechanic->id)
            ->assertJsonPath('data.services.0.id', $service->id);
        $orderId = $response->json('data.id');
        $this->assertDatabaseHas('repair_orders', ['id' => $orderId, 'source' => 'Walk-in', 'appointment_at' => null, 'labor_total' => 900]);
        $this->postJson('/api/repair-orders/walk-in', $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('data.id', $orderId);
        $this->assertDatabaseCount('repair_orders', 1);
    }

    public function test_walk_in_rejects_vehicle_owned_by_another_customer(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::create(['full_name' => 'Existing owner']);
        $vehicle = Vehicle::create(['customer_id' => $customer->id, 'plate_no' => 'EXIST-1', 'make' => 'Honda', 'model' => 'City']);
        $service = Service::create(['name' => 'Inspection', 'base_price' => 500, 'is_active' => true]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/repair-orders/walk-in', [
            'request_key' => '8ee725fc-9f8d-4ed0-bdfc-7314330e9f20',
            'customer' => ['full_name' => 'Different person'],
            'vehicle_id' => $vehicle->id,
            'reported_problem' => 'Noise',
            'service_ids' => [$service->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->assertDatabaseCount('repair_orders', 0);
    }

    public function test_waitlist_parts_requests_timer_photos_and_audit_log_work(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $mechanicUser = User::factory()->create(['role' => 'mechanic']);
        $mechanic = Employee::create([
            'user_id' => $mechanicUser->id,
            'full_name' => 'Test Mechanic',
            'email' => 'mechanic-workflow@example.test',
            'position' => 'Mechanic',
        ]);
        $customer = Customer::create(['full_name' => 'Workflow Customer', 'email' => 'workflow@example.test']);
        $vehicle = Vehicle::create(['customer_id' => $customer->id, 'plate_no' => 'WF-123', 'make' => 'Toyota', 'model' => 'Vios']);
        $order = RepairOrder::create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'In Progress',
        ]);
        $part = Part::create(['sku' => 'WF-PART-1', 'name' => 'Test Filter', 'stock_qty' => 5]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/appointment-waitlist', [
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'preferred_date' => now()->addDay()->toDateString(),
            'time_slot' => '09:30',
        ])->assertCreated()->assertJsonPath('data.status', 'Waiting');
        $this->getJson('/api/appointment-waitlist')->assertOk()->assertJsonPath('data.0.customer.id', $customer->id);

        Sanctum::actingAs($mechanicUser);
        $request = $this->postJson('/api/parts-requests', [
            'repair_order_id' => $order->id,
            'part_id' => $part->id,
            'quantity' => 2,
        ])->assertCreated()->assertJsonPath('data.status', 'Pending');
        $requestId = $request->json('data.id');
        $this->postJson("/api/repair-orders/{$order->id}/work/start")->assertCreated();
        $this->getJson("/api/repair-orders/{$order->id}/work/sessions")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/repair-orders/{$order->id}/work/stop")->assertOk();
        $this->putJson("/api/repair-orders/{$order->id}", [
            'inspection_checklist' => [['item' => 'Brakes', 'status' => 'Pass', 'note' => 'Good']],
        ])->assertOk()->assertJsonPath('data.inspection_checklist.0.status', 'Pass');
        $this->postJson("/api/repair-orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->create('inspection.png', 10, 'image/png'),
            'caption' => 'Brake check',
        ])->assertCreated();
        $this->getJson("/api/repair-orders/{$order->id}/photos")->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/parts-requests/{$requestId}", ['status' => 'Approved'])->assertOk()->assertJsonPath('data.status', 'Approved');
        $this->assertSame(3, $part->fresh()->stock_qty);
        $this->assertSame(2, (int) $order->fresh()->parts()->first()->pivot->quantity);
        $this->assertDatabaseHas('stock_adjustments', [
            'part_id' => $part->id,
            'adjusted_by' => $admin->id,
            'change' => -2,
            'previous_qty' => 5,
            'new_qty' => 3,
        ]);
        $this->getJson('/api/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.user.id', $admin->id)
            ->assertJsonPath('data.0.action', 'updated PartsRequest')
            ->assertJsonPath('data.0.details.before.status', 'Pending')
            ->assertJsonPath('data.0.details.after.status', 'Approved')
            ->assertJsonPath('data.0.details.changed_fields.0', 'status');
    }

    public function test_customer_reminder_command_sends_appointment_pickup_and_balance_emails_once_per_day(): void
    {
        Mail::fake();
        $customers = collect(['appointment', 'pickup', 'balance'])->map(fn (string $kind) => Customer::create([
            'full_name' => "{$kind} customer",
            'email' => "{$kind}@example.test",
        ]));

        foreach ($customers as $index => $customer) {
            $vehicle = Vehicle::create([
                'customer_id' => $customer->id,
                'plate_no' => 'REM-'.($index + 1),
                'make' => 'Toyota',
                'model' => 'Vios',
            ]);
            $kind = ['appointment', 'pickup', 'balance'][$index];
            $order = RepairOrder::create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'status' => $kind === 'pickup' ? 'Ready for Pickup' : 'Pending',
                'appointment_at' => $kind === 'appointment' ? now()->addDay() : null,
            ]);
            if ($kind === 'balance') {
                Invoice::create([
                    'repair_order_id' => $order->id,
                    'issued_at' => now()->subDays(8)->toDateString(),
                    'subtotal' => 100,
                    'tax' => 0,
                    'total' => 100,
                    'status' => 'Unpaid',
                ]);
            }
        }

        $this->artisan('workshop:send-customer-reminders')
            ->expectsOutput('Sent 3 customer reminder(s).')
            ->assertExitCode(0);
        Mail::assertSent(CustomerReminderMail::class, 3);

        $this->artisan('workshop:send-customer-reminders')
            ->expectsOutput('Sent 0 customer reminder(s).')
            ->assertExitCode(0);
        Mail::assertSent(CustomerReminderMail::class, 3);
    }

    public function test_admin_permission_matrix_is_enforced_by_api_middleware_and_policies(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        Sanctum::actingAs($admin);
        $settings = WorkshopSetting::allWithDefaults();
        $settings['role_permissions'] = [
            'manager' => ['can_manage_users' => false],
            'cashier' => ['can_view_customers' => false],
        ];
        $this->putJson('/api/settings', $settings)->assertOk();

        Sanctum::actingAs($manager);
        $this->getJson('/api/users')->assertForbidden();

        Sanctum::actingAs($cashier);
        $this->getJson('/api/customers')->assertForbidden();
        $this->getJson('/api/reports/sales')->assertOk();
    }

    public function test_admin_can_download_and_restore_a_valid_backup(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::create(['full_name' => 'Before restore', 'email' => 'restore@example.test']);
        $vehicle = Vehicle::create(['customer_id' => $customer->id, 'plate_no' => 'BK-123', 'make' => 'Toyota', 'model' => 'Vios']);
        $order = RepairOrder::create(['customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'status' => 'In Progress']);
        $photoPath = "repair-photos/{$order->id}/backup.png";
        Storage::disk('local')->put($photoPath, 'test photo bytes');
        RepairPhoto::create(['repair_order_id' => $order->id, 'user_id' => $admin->id, 'path' => $photoPath, 'caption' => 'Backup photo']);
        Sanctum::actingAs($admin);

        $download = $this->get('/api/backups/download')->assertOk();
        $backupJson = $download->streamedContent();
        $this->assertStringContainsString('carrepair-database-backup', $backupJson);
        Storage::disk('local')->delete($photoPath);
        $customer->update(['full_name' => 'Temporary change']);

        $this->postJson('/api/backups/restore', [
            'backup_file' => UploadedFile::fake()->createWithContent('backup.json', $backupJson),
            'confirmation' => 'RESTORE',
        ])->assertOk()->assertJsonPath('message', 'Backup restored successfully. All users should sign in again.');

        $this->assertSame('Before restore', Customer::findOrFail($customer->id)->full_name);
        Storage::disk('local')->assertExists($photoPath);
    }
}
