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
        $validated = $request->validate([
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
        ]);

        foreach ($validated as $key => $value) {
            $stored = is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '');
            WorkshopSetting::updateOrCreate(['key' => $key], ['value' => $stored]);
        }

        return response()->json([
            'message' => 'System settings updated successfully.',
            'data' => WorkshopSetting::allWithDefaults(),
        ]);
    }
}
