<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveInvoiceRequest;
use App\Mail\InvoiceReceiptMail;
use App\Models\Invoice;
use App\Models\RepairOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class InvoiceController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Invoice::class);

        $query = Invoice::with([
            'repairOrder.customer',
            'repairOrder.vehicle',
            'repairOrder.services',
            'repairOrder.parts',
            'payments.reversal',
        ]);

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'Partial') {
                $status = 'Partially Paid';
            }
            if (in_array($status, Invoice::STATUSES, true)) {
                $query->where('status', $status);
            }
        }

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            $invId = preg_match('/^inv-?0*(\d+)$/i', $term, $m) ? (int) $m[1] : (ctype_digit($term) ? (int) $term : null);
            $roId = preg_match('/^ro-?0*(\d+)$/i', $term, $m2) ? (int) $m2[1] : (ctype_digit($term) ? (int) $term : null);

            $query->where(function (Builder $q) use ($term, $invId, $roId) {
                if ($invId !== null) {
                    $q->orWhere('id', $invId);
                }
                if ($roId !== null) {
                    $q->orWhere('repair_order_id', $roId);
                }
                $q->orWhere('status', 'like', "%{$term}%")
                    ->orWhereHas('repairOrder.customer', function (Builder $cq) use ($term) {
                        $cq->where('full_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%");
                    })
                    ->orWhereHas('repairOrder.vehicle', function (Builder $vq) use ($term) {
                        $vq->where('plate_no', 'like', "%{$term}%")
                            ->orWhere('make', 'like', "%{$term}%")
                            ->orWhere('model', 'like', "%{$term}%");
                    });
            });
        }

        $paginated = $query->latest('id')->paginate($this->perPage($request));

        return response()->json(array_merge($paginated->toArray(), [
            'summary' => Invoice::billingSummary(),
        ]));
    }

    public function store(SaveInvoiceRequest $request): JsonResponse
    {
        Gate::authorize('create', Invoice::class);

        $data = $request->validated();
        $order = RepairOrder::findOrFail($data['repair_order_id']);
        if ($order->status === 'Cancelled') {
            throw ValidationException::withMessages([
                'repair_order_id' => ['Cannot create an invoice for a cancelled repair order.'],
            ]);
        }

        if (! isset($data['subtotal'])) {
            $data['subtotal'] = (float) $order->labor_total + (float) $order->parts_total;
        }

        $data['total'] = round((float) $data['subtotal'] + (float) $data['tax'], 2);

        return $this->created(
            Invoice::create($data)->load(['repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.services', 'repairOrder.parts', 'payments.reversal'])
        );
    }

    public function show(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        return response()->json(
            $invoice->load(['repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.mechanic', 'repairOrder.services', 'repairOrder.parts', 'payments.reversal'])
        );
    }

    public function sendReceipt(Invoice $invoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        $invoice->load(['repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.mechanic', 'repairOrder.services', 'repairOrder.parts', 'payments.reversal']);
        $email = trim((string) ($invoice->repairOrder?->customer?->email ?? ''));

        if ($email === '') {
            throw ValidationException::withMessages([
                'email' => ['Customer does not have an email address on file.'],
            ]);
        }

        $mailer = (string) config('mail.default', 'log');

        try {
            Mail::to($email)->send(new InvoiceReceiptMail($invoice));
            $isQueued = config('queue.default', 'sync') !== 'sync';
            $status = $mailer === 'log' ? 'logged' : ($isQueued ? 'queued' : 'sent');

            return response()->json([
                'message' => 'Invoice receipt processed.',
                'email' => [
                    'status' => $status,
                    'driver' => $mailer,
                    'recipient' => $email,
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Failed to send invoice receipt email.',
                'email' => [
                    'status' => 'failed',
                    'driver' => $mailer,
                    'recipient' => $email,
                    'error' => $e->getMessage(),
                ],
            ], 500);
        }
    }

    public function update(SaveInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        $data = $request->validated();
        if (($data['status'] ?? null) === 'Void' && $invoice->payments()->exists()) {
            return response()->json([
                'message' => 'Invoice with recorded payments cannot be voided directly. Use an audited reversal workflow.',
            ], 409);
        }

        $invoice->update($data);

        return $this->updated($invoice->load(['repairOrder.customer', 'repairOrder.vehicle', 'payments.reversal']));
    }

    public function destroy(Invoice $invoice): JsonResponse
    {
        Gate::authorize('delete', $invoice);

        if ($invoice->payments()->exists()) {
            return response()->json([
                'message' => 'Invoice with payments cannot be deleted.',
            ], 409);
        }

        $invoice->delete();

        return response()->json(['message' => 'Invoice deleted']);
    }
}
