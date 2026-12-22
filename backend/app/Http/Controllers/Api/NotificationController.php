<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\PartsRequest;
use App\Models\RepairOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user?->role ?? 'staff';

        if (in_array($role, ['admin', 'manager'], true)) {
            $items = $this->buildAdminNotifications($role === 'admin');
        } elseif ($role === 'mechanic') {
            $items = $this->buildMechanicNotifications($user->id);
        } else {
            $items = $this->buildStaffNotifications();
        }

        return response()->json([
            'role' => $role,
            'count' => count($items),
            'data' => $items,
        ]);
    }

    private function buildAdminNotifications(bool $includeAccountRequests): array
    {
        $items = [];

        // Account requests require administrator approval and stay visible until reviewed.
        if ($includeAccountRequests) {
            $pendingAccounts = User::where('registration_status', 'pending')
                ->latest('created_at')
                ->limit(8)
                ->get(['id', 'name', 'email', 'role', 'created_at']);

            foreach ($pendingAccounts as $account) {
                $roleLabel = $account->role === 'mechanic' ? 'Mechanic' : 'Staff / Receptionist';
                $items[] = [
                    'id' => "account-request-{$account->id}",
                    'category' => 'Account Request',
                    'severity' => 'urgent',
                    'title' => "{$account->name} requested an account",
                    'detail' => "{$roleLabel} · {$account->email} · Submitted {$account->created_at?->format('M d, g:i A')}",
                    'link' => '/employees?tab=users',
                ];
            }
        }

        // 1. Low inventory alerts
        $lowParts = Part::whereColumn('stock_qty', '<=', 'reorder_level')
            ->orderBy('stock_qty')
            ->limit(4)
            ->get(['id', 'sku', 'name', 'stock_qty', 'reorder_level']);

        foreach ($lowParts as $part) {
            $items[] = [
                'id' => "low-stock-{$part->id}",
                'category' => 'Inventory Alert',
                'severity' => $part->stock_qty === 0 ? 'urgent' : 'warn',
                'title' => "{$part->name} ({$part->sku}) is low on stock",
                'detail' => "{$part->stock_qty} left in stock (reorder threshold: {$part->reorder_level}).",
                'link' => '/inventory',
            ];
        }

        // 2. New pending appointments
        $pendingBookings = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no,make,model'])
            ->whereNotNull('appointment_at')
            ->where('status', 'Pending')
            ->latest('id')
            ->limit(4)
            ->get();

        foreach ($pendingBookings as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "appt-{$order->id}",
                'category' => 'New Appointment',
                'severity' => 'info',
                'title' => "{$ref} awaiting confirmation",
                'detail' => ($order->customer?->full_name ?? 'Customer').' · '.($order->vehicle?->plate_no ?? '').' scheduled '.$order->appointment_at?->format('M d, g:i A'),
                'link' => '/repairs',
            ];
        }

        // New walk-in records need front-desk review even though they have no appointment time.
        $newWalkIns = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no,make,model'])
            ->where('source', 'Walk-in')
            ->where('created_at', '>=', now()->subDay())
            ->latest('created_at')
            ->limit(4)
            ->get();

        foreach ($newWalkIns as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "walk-in-{$order->id}",
                'category' => 'New Walk-in',
                'severity' => 'info',
                'title' => "{$ref} registered as a walk-in",
                'detail' => ($order->customer?->full_name ?? 'Customer').' · '.($order->vehicle?->plate_no ?? 'Vehicle'),
                'link' => '/repairs',
            ];
        }

        $pendingPartsRequests = PartsRequest::with(['part:id,name,sku', 'requester:id,name', 'repairOrder:id'])
            ->where('status', 'Pending')
            ->latest('created_at')
            ->limit(4)
            ->get();

        foreach ($pendingPartsRequests as $partsRequest) {
            $items[] = [
                'id' => "parts-request-{$partsRequest->id}",
                'category' => 'Parts Request',
                'severity' => 'warn',
                'title' => 'A spare-parts request needs review',
                'detail' => ($partsRequest->part?->name ?? 'Part').' · Qty '.$partsRequest->quantity.' · Requested by '.($partsRequest->requester?->name ?? 'Mechanic'),
                'link' => '/repairs',
            ];
        }

        // 3. Repair order updates (Waiting Approval / Quality Check / Ready for Pickup)
        $updates = RepairOrder::with(['vehicle:id,plate_no,make,model', 'mechanic:id,full_name'])
            ->whereIn('status', ['Waiting Approval', 'Quality Check', 'Ready for Pickup'])
            ->latest('updated_at')
            ->limit(4)
            ->get();

        foreach ($updates as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "ro-update-{$order->id}",
                'category' => 'Repair Update',
                'severity' => $order->status === 'Waiting Approval' ? 'warn' : 'good',
                'title' => "{$ref} is {$order->status}",
                'detail' => ($order->vehicle ? "{$order->vehicle->make} {$order->vehicle->model} ({$order->vehicle->plate_no})" : 'Vehicle')
                    .($order->recommended_services ? " · Recommended: {$order->recommended_services}" : ''),
                'link' => '/repairs',
            ];
        }

        // 4. Recent customer registrations (last 48h)
        $recentCustomersCount = Customer::where('created_at', '>=', now()->subHours(48))->count();
        if ($recentCustomersCount > 0) {
            $items[] = [
                'id' => 'new-customers-48h',
                'category' => 'Customer Registration',
                'severity' => 'info',
                'title' => "{$recentCustomersCount} new customer(s) registered recently",
                'detail' => 'Registered within the last 48 hours via online booking or walk-in desk.',
                'link' => '/customers',
            ];
        }

        // 5. Financial & operational alerts
        $unpaidInvoices = Invoice::whereIn('status', ['Unpaid', 'Partially Paid'])->count();
        if ($unpaidInvoices > 0) {
            $summary = Invoice::billingSummary();
            $items[] = [
                'id' => 'receivables-alert',
                'category' => 'Financial Alert',
                'severity' => 'warn',
                'title' => "{$unpaidInvoices} open invoice(s) with balance due",
                'detail' => 'Total collectible balance: PHP '.number_format((float) $summary['outstanding_balance'], 2),
                'link' => '/sales',
            ];
        }

        return array_slice($items, 0, 12);
    }

    private function buildStaffNotifications(): array
    {
        $items = [];
        $today = now()->toDateString();

        // 1. New appointments awaiting confirmation
        $pending = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no,make,model'])
            ->whereNotNull('appointment_at')
            ->where('status', 'Pending')
            ->latest('id')
            ->limit(4)
            ->get();

        foreach ($pending as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "staff-pending-{$order->id}",
                'category' => 'New Appointment',
                'severity' => 'warn',
                'title' => "{$ref} needs confirmation",
                'detail' => ($order->customer?->full_name ?? 'Customer').' · '.$order->appointment_at?->format('M d, g:i A'),
                'link' => '/repairs',
            ];
        }

        $newWalkIns = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no'])
            ->where('source', 'Walk-in')
            ->where('created_at', '>=', now()->subDay())
            ->latest('created_at')
            ->limit(4)
            ->get();

        foreach ($newWalkIns as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "staff-walk-in-{$order->id}",
                'category' => 'New Walk-in',
                'severity' => 'info',
                'title' => "{$ref} arrived as a walk-in",
                'detail' => ($order->customer?->full_name ?? 'Customer').' · '.($order->vehicle?->plate_no ?? 'Vehicle'),
                'link' => '/repairs',
            ];
        }

        $pendingPartsRequests = PartsRequest::with(['part:id,name,sku', 'requester:id,name'])
            ->where('status', 'Pending')
            ->latest('created_at')
            ->limit(4)
            ->get();

        foreach ($pendingPartsRequests as $partsRequest) {
            $items[] = [
                'id' => "staff-parts-request-{$partsRequest->id}",
                'category' => 'Parts Request',
                'severity' => 'warn',
                'title' => 'A spare-parts request needs review',
                'detail' => ($partsRequest->part?->name ?? 'Part').' · Qty '.$partsRequest->quantity.' · '.($partsRequest->requester?->name ?? 'Mechanic'),
                'link' => '/repairs',
            ];
        }

        // 2. Customer check-in reminders (today's confirmed appointments not checked in yet)
        $checkIns = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no,make,model'])
            ->whereDate('appointment_at', $today)
            ->where('status', 'Confirmed')
            ->whereNull('checked_in_at')
            ->orderBy('appointment_at')
            ->limit(4)
            ->get();

        foreach ($checkIns as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "checkin-{$order->id}",
                'category' => 'Check-In Reminder',
                'severity' => 'info',
                'title' => "Today's arrival: {$ref} ({$order->vehicle?->plate_no})",
                'detail' => ($order->customer?->full_name ?? 'Customer').' scheduled at '.$order->appointment_at?->format('g:i A'),
                'link' => '/staff/dashboard',
            ];
        }

        // 3. Mechanic additional repair approvals & Quality Check completions
        $waitingApproval = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no'])
            ->whereIn('status', ['Waiting Approval', 'Quality Check'])
            ->latest('updated_at')
            ->limit(3)
            ->get();

        foreach ($waitingApproval as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "approval-{$order->id}",
                'category' => 'Repair Progress',
                'severity' => 'warn',
                'title' => "{$ref} marked {$order->status}",
                'detail' => $order->recommended_services
                    ? "Mechanic recommends: {$order->recommended_services}"
                    : "Coordinate next step for {$order->customer?->full_name} ({$order->vehicle?->plate_no}).",
                'link' => '/repairs',
            ];
        }

        // 4. Vehicles awaiting pickup
        $pickupOrders = RepairOrder::with(['customer:id,full_name', 'vehicle:id,plate_no,make,model'])
            ->where('status', 'Ready for Pickup')
            ->latest('updated_at')
            ->limit(4)
            ->get();

        foreach ($pickupOrders as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $items[] = [
                'id' => "pickup-{$order->id}",
                'category' => 'Awaiting Pickup',
                'severity' => 'good',
                'title' => "{$ref} is Ready for Pickup",
                'detail' => ($order->customer?->full_name ?? 'Customer')." · {$order->vehicle?->make} {$order->vehicle?->model} ({$order->vehicle?->plate_no})",
                'link' => '/staff/dashboard',
            ];
        }

        return array_slice($items, 0, 12);
    }

    private function buildMechanicNotifications(int $userId): array
    {
        $items = [];
        $today = now()->toDateString();

        $assignedOrders = RepairOrder::with(['vehicle:id,plate_no,make,model', 'services:id,name', 'parts:id,name,sku,stock_qty,reorder_level'])
            ->whereHas('mechanic', fn ($q) => $q->where('user_id', $userId))
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->orderByDesc('updated_at')
            ->get();

        foreach ($assignedOrders as $order) {
            $ref = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $vehLabel = $order->vehicle ? "{$order->vehicle->make} {$order->vehicle->model} ({$order->vehicle->plate_no})" : 'Assigned Vehicle';

            // Priority updates
            if (in_array($order->priority ?? 'Normal', ['Urgent', 'High'], true)) {
                $items[] = [
                    'id' => "mech-prio-{$order->id}",
                    'category' => 'Priority Task',
                    'severity' => 'urgent',
                    'title' => "{$order->priority} Priority: {$ref} — {$vehLabel}",
                    'detail' => $order->notes ?: ($order->services->pluck('name')->implode(', ') ?: 'Immediate inspection requested.'),
                    'link' => '/mechanic/repairs?tab=orders',
                ];
            }

            // New assigned orders awaiting inspection/start
            if (in_array($order->status, ['Pending', 'Confirmed'], true)) {
                $items[] = [
                    'id' => "mech-new-{$order->id}",
                    'category' => 'New Assignment',
                    'severity' => 'info',
                    'title' => "Assigned {$ref}: {$vehLabel}",
                    'detail' => 'Services: '.($order->services->pluck('name')->implode(', ') ?: 'General Inspection'),
                    'link' => '/mechanic/repairs?tab=inspection',
                ];
            }

            // Today's scheduled reminder
            if ($order->appointment_at && $order->appointment_at->toDateString() === $today) {
                $items[] = [
                    'id' => "mech-today-{$order->id}",
                    'category' => 'Schedule Reminder',
                    'severity' => 'warn',
                    'title' => "Today at {$order->appointment_at->format('g:i A')}: {$ref}",
                    'detail' => "{$vehLabel} · Status: {$order->status}",
                    'link' => '/mechanic/dashboard',
                ];
            }
        }

        // Spare parts availability notice for low/out-of-stock shop parts
        $outOfStockCount = Part::where('stock_qty', '<=', 0)->count();
        $lowStockCount = Part::where('stock_qty', '>', 0)->whereColumn('stock_qty', '<=', 'reorder_level')->count();
        if ($outOfStockCount > 0 || $lowStockCount > 0) {
            $items[] = [
                'id' => 'mech-parts-stock',
                'category' => 'Parts Availability',
                'severity' => $outOfStockCount > 0 ? 'urgent' : 'warn',
                'title' => "{$outOfStockCount} out-of-stock · {$lowStockCount} low-stock spare part(s)",
                'detail' => 'Check stock counts before requesting parts on active repair jobs.',
                'link' => '/mechanic/repairs?tab=parts',
            ];
        }

        return array_slice($items, 0, 12);
    }
}
