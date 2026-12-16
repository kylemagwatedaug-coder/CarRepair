<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ReversePaymentRequest;
use App\Http\Requests\Api\SavePaymentRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentReversal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PaymentController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);

        $query = Payment::with([
            'invoice.repairOrder.customer',
            'invoice.repairOrder.vehicle',
            'reversal.reversedByUser',
        ]);

        $status = $request->string('status')->toString();
        if ($status === 'Recorded') {
            $query->whereDoesntHave('reversal');
        } elseif ($status === 'Reversed') {
            $query->whereHas('reversal');
        }

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            $payId = preg_match('/^pay-?0*(\d+)$/i', $term, $m) ? (int) $m[1] : (ctype_digit($term) ? (int) $term : null);
            $invId = preg_match('/^inv-?0*(\d+)$/i', $term, $m2) ? (int) $m2[1] : (ctype_digit($term) ? (int) $term : null);

            $query->where(function (Builder $q) use ($term, $payId, $invId) {
                if ($payId !== null) {
                    $q->orWhere('id', $payId);
                }
                if ($invId !== null) {
                    $q->orWhere('invoice_id', $invId);
                }
                $q->orWhere('method', 'like', "%{$term}%")
                    ->orWhere('reference_no', 'like', "%{$term}%")
                    ->orWhereHas('invoice.repairOrder.customer', function (Builder $cq) use ($term) {
                        $cq->where('full_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%");
                    })
                    ->orWhereHas('invoice.repairOrder.vehicle', function (Builder $vq) use ($term) {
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

    public function store(SavePaymentRequest $request): JsonResponse
    {
        Gate::authorize('create', Payment::class);

        $data = $request->validated();

        $payment = DB::transaction(function () use ($data) {
            $invoice = Invoice::whereKey($data['invoice_id'])->lockForUpdate()->firstOrFail();

            if ($invoice->status === 'Void') {
                throw ValidationException::withMessages([
                    'invoice_id' => ['Cannot record a payment against a void invoice.'],
                ]);
            }

            $netPaid = $invoice->netPaidAmount();
            $nextPaid = $netPaid + (float) $data['amount'];

            if ($nextPaid > (float) $invoice->total + 0.0001) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment exceeds the remaining invoice balance.'],
                ]);
            }

            $payment = Payment::create($data);
            $this->syncInvoiceStatus($invoice, $nextPaid);

            return $payment->load(['invoice.repairOrder.customer', 'reversal.reversedByUser']);
        });

        return $this->created($payment);
    }

    public function show(Payment $payment): JsonResponse
    {
        Gate::authorize('view', $payment);

        return response()->json(
            $payment->load(['invoice.repairOrder.customer', 'reversal.reversedByUser'])
        );
    }

    public function reverse(ReversePaymentRequest $request, Payment $payment): JsonResponse
    {
        Gate::authorize('reverse', $payment);

        $reason = $request->validated('reason');
        $userId = $request->user()->id;

        $reversed = DB::transaction(function () use ($payment, $reason, $userId) {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($lockedPayment->invoice_id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->reversal()->exists()) {
                return null;
            }

            PaymentReversal::create([
                'payment_id' => $lockedPayment->id,
                'reversed_by' => $userId,
                'reversed_at' => now(),
                'amount' => $lockedPayment->amount,
                'reason' => $reason,
            ]);

            $this->syncInvoiceStatus($invoice, $invoice->netPaidAmount());

            return $lockedPayment->fresh(['invoice.repairOrder.customer', 'reversal.reversedByUser']);
        });

        if (! $reversed) {
            return response()->json(['message' => 'Payment has already been reversed.'], 409);
        }

        return response()->json([
            'message' => 'Payment reversed successfully',
            'data' => $reversed,
        ]);
    }

    public function update(Request $request, Payment $payment): JsonResponse
    {
        return response()->json([
            'message' => 'Payments are immutable. Use the audited reversal endpoint rather than editing a posted payment.',
        ], 409);
    }

    public function destroy(Payment $payment): JsonResponse
    {
        return response()->json([
            'message' => 'Payments cannot be deleted. Use the audited reversal endpoint instead.',
        ], 409);
    }

    private function syncInvoiceStatus(Invoice $invoice, float $netPaid): void
    {
        if ($invoice->status === 'Void') {
            return;
        }

        $status = 'Unpaid';
        if ($netPaid >= (float) $invoice->total - 0.0001) {
            $status = 'Paid';
        } elseif ($netPaid > 0) {
            $status = 'Partially Paid';
        }

        $invoice->update(['status' => $status]);
    }
}
