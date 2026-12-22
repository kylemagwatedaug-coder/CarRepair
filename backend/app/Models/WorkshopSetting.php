<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WorkshopSetting extends Model
{
    protected $table = 'workshop_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public const DEFAULTS = [
        'workshop_name' => 'Pitstop Auto Hub',
        'business_hours' => 'Mon–Sat · 8:00 AM – 5:30 PM',
        'contact_phone' => '0917-000-0001',
        'contact_email' => 'support@pitstopautohub.local',
        'address' => 'Digos City, Davao del Sur',
        'bay_slot_capacity' => '2',
        'downpayment_percent' => '50',
        'default_tax_rate' => '12',
        'allow_staff_payments' => '1',
        'allow_staff_inventory' => '0',
    ];

    public static function allWithDefaults(): array
    {
        $values = self::DEFAULTS;
        $rolePermissions = [];

        try {
            if (Schema::hasTable('workshop_settings')) {
                $stored = self::query()->pluck('value', 'key')->all();
                foreach ($stored as $k => $v) {
                    if (array_key_exists($k, $values) && $v !== null) {
                        $values[$k] = (string) $v;
                    }
                }
                $rolePermissions = json_decode((string) ($stored['role_permissions'] ?? ''), true) ?: [];
            }
        } catch (Throwable) {
            // Fall back to defaults safely
        }

        return [
            'workshop_name' => $values['workshop_name'],
            'business_hours' => $values['business_hours'],
            'contact_phone' => $values['contact_phone'],
            'contact_email' => $values['contact_email'],
            'address' => $values['address'],
            'bay_slot_capacity' => (int) $values['bay_slot_capacity'],
            'downpayment_percent' => (int) $values['downpayment_percent'],
            'default_tax_rate' => (float) $values['default_tax_rate'],
            'allow_staff_payments' => in_array($values['allow_staff_payments'], ['1', 'true', true, 1], true),
            'allow_staff_inventory' => in_array($values['allow_staff_inventory'], ['1', 'true', true, 1], true),
            'role_permissions' => $rolePermissions,
        ];
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $all = self::allWithDefaults();

        return array_key_exists($key, $all) ? (bool) $all[$key] : $default;
    }

    public static function permissionsForRole(string $role): array
    {
        $settings = self::allWithDefaults();
        $all = [
            'can_manage_users' => true,
            'can_manage_settings' => true,
            'can_manage_services' => true,
            'can_view_customers' => true,
            'can_manage_customers' => true,
            'can_manage_repairs' => true,
            'can_approve_parts_requests' => true,
            'can_view_repair_reports' => true,
            'can_manage_inventory' => true,
            'can_view_inventory' => true,
            'can_view_inventory_reports' => true,
            'can_process_payments' => true,
            'can_view_financial_reports' => true,
        ];
        $defaults = [
            'manager' => $all,
            'service_advisor' => [
                'can_manage_users' => false, 'can_manage_settings' => false, 'can_manage_services' => false,
                'can_view_customers' => true, 'can_manage_customers' => true, 'can_manage_repairs' => true,
                'can_approve_parts_requests' => true,
                'can_view_repair_reports' => true,
                'can_manage_inventory' => (bool) $settings['allow_staff_inventory'],
                'can_view_inventory' => true,
                'can_view_inventory_reports' => true,
                'can_process_payments' => (bool) $settings['allow_staff_payments'], 'can_view_financial_reports' => false,
            ],
            'staff' => [
                'can_manage_users' => false, 'can_manage_settings' => false, 'can_manage_services' => false,
                'can_view_customers' => true, 'can_manage_customers' => true, 'can_manage_repairs' => true,
                'can_approve_parts_requests' => true,
                'can_view_repair_reports' => true,
                'can_manage_inventory' => (bool) $settings['allow_staff_inventory'],
                'can_view_inventory' => true,
                'can_view_inventory_reports' => true,
                'can_process_payments' => (bool) $settings['allow_staff_payments'], 'can_view_financial_reports' => false,
            ],
            'cashier' => [
                'can_manage_users' => false, 'can_manage_settings' => false, 'can_manage_services' => false,
                'can_view_customers' => true, 'can_manage_customers' => false, 'can_manage_repairs' => false, 'can_manage_inventory' => false,
                'can_view_inventory' => true,
                'can_approve_parts_requests' => false,
                'can_view_repair_reports' => true,
                'can_view_inventory_reports' => true,
                'can_process_payments' => true, 'can_view_financial_reports' => true,
            ],
            'mechanic' => [
                'can_manage_users' => false, 'can_manage_settings' => false, 'can_manage_services' => false,
                'can_view_customers' => false, 'can_manage_customers' => false, 'can_manage_repairs' => true, 'can_manage_inventory' => false,
                'can_view_inventory' => true,
                'can_approve_parts_requests' => false,
                'can_view_repair_reports' => true,
                'can_view_inventory_reports' => true,
                'can_process_payments' => false, 'can_view_financial_reports' => false,
            ],
        ];
        if ($role === 'admin') return $all;
        $base = $defaults[$role] ?? $defaults['staff'];
        $custom = $settings['role_permissions'][$role] ?? [];
        foreach ($base as $key => $value) {
            if (isset($custom[$key]) && is_bool($custom[$key])) $base[$key] = $custom[$key];
        }
        return $base;
    }
}
