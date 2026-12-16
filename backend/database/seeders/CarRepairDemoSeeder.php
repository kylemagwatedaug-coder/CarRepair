<?php

namespace Database\Seeders;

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
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CarRepairDemoSeeder extends Seeder
{
    public function run(): void
    {
        $adminUser = User::firstOrCreate(
            ['email' => 'admin@carrepair.local'],
            [
                'name' => 'Admin User',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'is_active' => true,
            ]
        );

        Employee::firstOrCreate(
            ['email' => 'admin@carrepair.local'],
            [
                'user_id' => $adminUser->id,
                'full_name' => 'Admin User',
                'phone' => '09170000001',
                'position' => 'Administrator',
                'hire_date' => '2025-01-10',
                'status' => 'Active',
            ]
        );

        $mechanicsData = [
            [
                'email' => 'ramon@carrepair.local',
                'full_name' => 'Ramon Dela Cruz',
                'phone' => '09170000002',
                'position' => 'General Maintenance Mechanic',
                'hire_date' => '2025-03-01',
            ],
            [
                'email' => 'marco@carrepair.local',
                'full_name' => 'Marco Villanueva',
                'phone' => '09170000003',
                'position' => 'Engine Repair Mechanic',
                'hire_date' => '2025-04-10',
            ],
            [
                'email' => 'allan@carrepair.local',
                'full_name' => 'Allan Bautista',
                'phone' => '09170000004',
                'position' => 'Brake Repair Mechanic',
                'hire_date' => '2025-05-15',
            ],
            [
                'email' => 'dennis@carrepair.local',
                'full_name' => 'Dennis Navarro',
                'phone' => '09170000005',
                'position' => 'Electrical Repair Mechanic',
                'hire_date' => '2025-06-01',
            ],
            [
                'email' => 'joel@carrepair.local',
                'full_name' => 'Joel Mendoza',
                'phone' => '09170000006',
                'position' => 'Oil Change Mechanic',
                'hire_date' => '2025-07-12',
            ],
            [
                'email' => 'carlo@carrepair.local',
                'full_name' => 'Carlo Aquino',
                'phone' => '09170000007',
                'position' => 'Tire and Wheel Services Mechanic',
                'hire_date' => '2025-08-20',
            ],
            [
                'email' => 'miguel.mech@carrepair.local',
                'full_name' => 'Miguel Tolentino',
                'phone' => '09170000008',
                'position' => 'Oil Change Mechanic',
                'hire_date' => '2025-09-05',
            ],
            [
                'email' => 'rafael@carrepair.local',
                'full_name' => 'Rafael Soriano',
                'phone' => '09170000009',
                'position' => 'Brake Repair Mechanic',
                'hire_date' => '2025-09-18',
            ],
            [
                'email' => 'jomar@carrepair.local',
                'full_name' => 'Jomar Castillo',
                'phone' => '09170000010',
                'position' => 'Engine Repair Mechanic',
                'hire_date' => '2025-10-02',
            ],
            [
                'email' => 'bryan@carrepair.local',
                'full_name' => 'Bryan Reyes',
                'phone' => '09170000011',
                'position' => 'General Maintenance Mechanic',
                'hire_date' => '2025-10-15',
            ],
        ];

        $mechanics = [];
        foreach ($mechanicsData as $data) {
            $mechUser = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['full_name'],
                    'password' => Hash::make('password'),
                    'role' => 'mechanic',
                    'is_active' => true,
                ]
            );

            $existingEmployee = Employee::where('email', $data['email'])->first();

            $mechanics[] = Employee::updateOrCreate(
                ['email' => $data['email']],
                [
                    'user_id' => $mechUser->id,
                    'full_name' => $data['full_name'],
                    'phone' => $data['phone'],
                    'position' => $data['position'],
                    'hire_date' => $data['hire_date'],
                    'status' => $existingEmployee?->status ?? 'Active',
                ]
            );
        }

        $mechanic = $mechanics[0];

        $customer1 = Customer::firstOrCreate(
            ['email' => 'miguel.santos@example.test'],
            [
                'full_name' => 'Miguel Santos',
                'phone' => '09171234567',
                'address' => 'Digos City, Davao del Sur',
            ]
        );

        $customer2 = Customer::firstOrCreate(
            ['email' => 'angela.reyes@example.test'],
            [
                'full_name' => 'Angela Reyes',
                'phone' => '09282345678',
                'address' => 'Bansalan, Davao del Sur',
            ]
        );

        $vehicle1 = Vehicle::firstOrCreate(
            ['plate_no' => 'ABC-1234'],
            [
                'customer_id' => $customer1->id,
                'make' => 'Toyota',
                'model' => 'Vios',
                'year' => 2020,
                'mileage' => 45000,
            ]
        );

        $vehicle2 = Vehicle::firstOrCreate(
            ['plate_no' => 'DEF-5678'],
            [
                'customer_id' => $customer2->id,
                'make' => 'Honda',
                'model' => 'City',
                'year' => 2019,
                'mileage' => 52000,
            ]
        );

        // Deactivate legacy duplicate demo names if present from an earlier seed
        Service::whereIn('name', [
            'Change Oil & Filter',
            'Brake System Inspection & Pad Replacement',
        ])->update(['is_active' => false]);

        $oilService = Service::firstOrCreate(
            ['name' => 'Oil Change'],
            [
                'labor_hours' => 1.00,
                'base_price' => 500.00,
                'description' => 'Keep your engine running smoothly.',
                'is_active' => true,
            ]
        );

        $brakeService = Service::firstOrCreate(
            ['name' => 'Brake Repair'],
            [
                'labor_hours' => 2.00,
                'base_price' => 1200.00,
                'description' => 'Drive safely with reliable brakes.',
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['name' => 'Engine Repair'],
            [
                'labor_hours' => 3.50,
                'base_price' => 2500.00,
                'description' => 'Fix engine issues and performance.',
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['name' => 'Tire and Wheel Services'],
            [
                'labor_hours' => 1.50,
                'base_price' => 900.00,
                'description' => 'New tires, balancing and alignment.',
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['name' => 'Electrical Repair'],
            [
                'labor_hours' => 2.00,
                'base_price' => 1400.00,
                'description' => 'Fix electrical problems with precision.',
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['name' => 'General Maintenance'],
            [
                'labor_hours' => 1.50,
                'base_price' => 1000.00,
                'description' => 'Regular maintenance for a longer life.',
                'is_active' => true,
            ]
        );

        $supplier = Supplier::firstOrCreate(
            ['name' => 'Sample Auto Parts Supplier'],
            [
                'contact_no' => '09000000001',
                'email' => 'supply@example.test',
                'address' => 'Rizal Ave, Digos City, Davao del Sur',
            ]
        );

        $oilPart = Part::firstOrCreate(
            ['sku' => 'OIL-5W30'],
            [
                'supplier_id' => $supplier->id,
                'name' => 'Engine Oil 5W-30',
                'stock_qty' => 4,
                'reorder_level' => 10,
                'unit_cost' => 350.00,
                'unit_price' => 450.00,
            ]
        );

        $brakePad = Part::firstOrCreate(
            ['sku' => 'BRK-SD02'],
            [
                'supplier_id' => $supplier->id,
                'name' => 'Brake Pad Set',
                'stock_qty' => 2,
                'reorder_level' => 6,
                'unit_cost' => 1200.00,
                'unit_price' => 1750.00,
            ]
        );

        $order1 = RepairOrder::firstOrCreate(
            ['customer_id' => $customer1->id, 'vehicle_id' => $vehicle1->id, 'status' => 'In Progress'],
            [
                'mechanic_id' => $mechanic->id,
                'opened_at' => now()->subDays(1),
                'diagnosis' => 'Worn front brake pads',
                'notes' => 'Customer requested OEM-grade brake pads',
                'labor_total' => 1200.00,
                'parts_total' => 1750.00,
            ]
        );

        if ($order1->services()->count() === 0) {
            $order1->services()->attach($brakeService->id, ['hours_billed' => 2.00, 'price' => 1200.00]);
        }
        if ($order1->parts()->count() === 0) {
            $order1->parts()->attach($brakePad->id, ['quantity' => 1, 'unit_price' => 1750.00]);
        }

        $order2 = RepairOrder::firstOrCreate(
            ['customer_id' => $customer2->id, 'vehicle_id' => $vehicle2->id, 'status' => 'Completed'],
            [
                'mechanic_id' => $mechanic->id,
                'opened_at' => now()->subDays(3),
                'closed_at' => now()->subDays(2),
                'diagnosis' => 'Scheduled 50,000 km preventive maintenance',
                'labor_total' => 500.00,
                'parts_total' => 450.00,
            ]
        );

        if ($order2->services()->count() === 0) {
            $order2->services()->attach($oilService->id, ['hours_billed' => 1.00, 'price' => 500.00]);
        }
        if ($order2->parts()->count() === 0) {
            $order2->parts()->attach($oilPart->id, ['quantity' => 1, 'unit_price' => 450.00]);
        }

        $invoice = Invoice::firstOrCreate(
            ['repair_order_id' => $order2->id],
            [
                'issued_at' => now()->subDays(2)->toDateString(),
                'subtotal' => 950.00,
                'tax' => 114.00,
                'total' => 1064.00,
                'status' => 'Paid',
            ]
        );

        if ($invoice->payments()->count() === 0) {
            Payment::create([
                'invoice_id' => $invoice->id,
                'paid_at' => now()->subDays(2)->toDateString(),
                'amount' => 1064.00,
                'method' => 'Cash',
                'reference_no' => 'OR-SAMPLE-001',
            ]);
        }
    }
}
