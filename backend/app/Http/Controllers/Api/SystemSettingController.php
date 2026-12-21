<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkshopSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => WorkshopSetting::allWithDefaults(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $permissionKeys = [
            'can_manage_users', 'can_manage_settings', 'can_manage_services', 'can_view_customers', 'can_manage_customers',
            'can_manage_repairs', 'can_approve_parts_requests', 'can_view_repair_reports', 'can_manage_inventory', 'can_view_inventory_reports', 'can_process_payments', 'can_view_financial_reports',
        ];
        $permissionRoles = ['manager', 'service_advisor', 'cashier', 'mechanic', 'staff'];
        $rules = [
            'workshop_name' => ['required', 'string', 'max:120'],
            'business_hours' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'bay_slot_capacity' => ['required', 'integer', 'min:1', 'max:20'],
            'downpayment_percent' => ['required', 'integer', 'min:10', 'max:100'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:50'],
            'allow_staff_payments' => ['required', 'boolean'],
            'allow_staff_inventory' => ['required', 'boolean'],
            'role_permissions' => ['sometimes', 'array:'.implode(',', $permissionRoles)],
        ];
        foreach ($permissionRoles as $role) {
            $rules["role_permissions.{$role}"] = ['sometimes', 'array:'.implode(',', $permissionKeys)];
            foreach ($permissionKeys as $permission) {
                $rules["role_permissions.{$role}.{$permission}"] = ['sometimes', 'boolean'];
            }
        }
        $validated = $request->validate($rules);

        if (isset($validated['role_permissions'])) {
            $validated['role_permissions'] = array_replace_recursive(
                WorkshopSetting::allWithDefaults()['role_permissions'],
                $validated['role_permissions']
            );
        }

        foreach ($validated as $key => $value) {
            $stored = $key === 'role_permissions'
                ? json_encode($value, JSON_THROW_ON_ERROR)
                : (is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? ''));
            WorkshopSetting::updateOrCreate(['key' => $key], ['value' => $stored]);
        }

        return response()->json([
            'message' => 'System settings updated successfully.',
            'data' => WorkshopSetting::allWithDefaults(),
        ]);
    }
}
