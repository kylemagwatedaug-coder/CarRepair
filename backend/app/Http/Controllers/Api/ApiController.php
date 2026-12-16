<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    protected function perPage(Request $request): int
    {
        return max(1, min($request->integer('per_page', 15), 100));
    }

    protected function list(Builder $query, Request $request): JsonResponse
    {
        $perPage = $this->perPage($request);

        $results = $query->when($request->filled('search'), function (Builder $q) use ($request) {
            $term = $request->string('search')->toString();
            $model = $q->getModel();
            $columns = array_intersect(
                ['name', 'full_name', 'email', 'plate_no', 'sku', 'status', 'position', 'reference_no'],
                $model->getFillable()
            );

            if ($columns === []) {
                return;
            }

            $q->where(function (Builder $sub) use ($columns, $term) {
                foreach ($columns as $column) {
                    $sub->orWhere($column, 'like', "%{$term}%");
                }
            });
        })->latest('id')->paginate($perPage);

        return response()->json($results);
    }

    protected function created(Model $model): JsonResponse
    {
        return response()->json([
            'message' => 'Created successfully',
            'data' => $model,
        ], 201);
    }

    protected function updated(Model $model): JsonResponse
    {
        return response()->json([
            'message' => 'Updated successfully',
            'data' => $model,
        ]);
    }
}
