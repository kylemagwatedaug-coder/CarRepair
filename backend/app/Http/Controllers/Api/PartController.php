<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\AdjustPartStockRequest;
use App\Http\Requests\Api\SavePartRequest;
use App\Models\Part;
use App\Models\StockAdjustment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PartController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Part::class);

        return $this->list(Part::with('supplier'), $request);
    }

    public function store(SavePartRequest $request): JsonResponse
    {
        Gate::authorize('create', Part::class);

        return $this->created(Part::create($request->validated())->load('supplier'));
    }

    public function show(Part $part): JsonResponse
    {
        Gate::authorize('view', $part);

        return response()->json(
            $part->load(['supplier', 'stockAdjustments.adjustedByUser'])
        );
    }

    public function update(SavePartRequest $request, Part $part): JsonResponse
    {
        Gate::authorize('update', $part);

        $part->update($request->validated());

        return $this->updated($part->load('supplier'));
    }

    public function adjustStock(AdjustPartStockRequest $request, Part $part): JsonResponse
    {
        Gate::authorize('adjustStock', $part);

        $data = $request->validated();
        $userId = $request->user()?->id;

        $result = DB::transaction(function () use ($part, $data, $userId) {
            $locked = Part::whereKey($part->id)->lockForUpdate()->firstOrFail();
            $previousQty = (int) $locked->stock_qty;
            $change = (int) $data['change'];
            $next = $previousQty + $change;

            if ($next < 0) {
                throw ValidationException::withMessages([
                    'change' => ['Stock cannot become negative.'],
                ]);
            }

            $locked->update(['stock_qty' => $next]);

            $adjustment = StockAdjustment::create([
                'part_id' => $locked->id,
                'adjusted_by' => $userId,
                'change' => $change,
                'previous_qty' => $previousQty,
                'new_qty' => $next,
                'reason' => $data['reason'],
                'adjusted_at' => now(),
            ]);

            return [
                'part' => $locked->load('supplier'),
                'adjustment' => $adjustment->load('adjustedByUser'),
            ];
        });

        return response()->json([
            'message' => 'Stock adjusted',
            'data' => $result['part'],
            'adjustment' => $result['adjustment'],
        ]);
    }

    public function stockHistory(Part $part): JsonResponse
    {
        Gate::authorize('view', $part);

        $history = $part->stockAdjustments()
            ->with('adjustedByUser:id,name,email,role')
            ->limit(25)
            ->get();

        return response()->json(['data' => $history]);
    }

    public function destroy(Part $part): JsonResponse
    {
        Gate::authorize('delete', $part);

        if ($part->repairOrders()->exists()) {
            return response()->json([
                'message' => 'Part is referenced by repair orders and cannot be deleted.',
            ], 409);
        }

        $part->delete();

        return response()->json(['message' => 'Part deleted']);
    }
}
