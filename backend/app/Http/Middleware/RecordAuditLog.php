<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\WorkshopSetting;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordAuditLog
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $model = collect(['repairOrder', 'user', 'customer', 'vehicle', 'part', 'invoice', 'payment', 'partsRequest', 'appointmentWaitlist', 'repairPhoto'])
            ->map(fn (string $key) => $request->route($key))
            ->first(fn ($value) => $value instanceof Model);
        $before = $model ? $this->safeAttributes($model->only($model->getFillable())) : null;
        $isSettings = class_basename((string) optional($route)->getControllerClass()) === 'SystemSettingController';
        if ($isSettings) $before = $this->safeAttributes(WorkshopSetting::allWithDefaults());

        $response = $next($request);
        if (! $request->user() || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || $response->getStatusCode() >= 400
            || str_starts_with($request->path(), 'api/backups/')) return $response;

        $after = null;
        $subjectId = $model?->getKey();
        if ($model && $request->method() !== 'DELETE') {
            try {
                $fresh = $model->fresh();
                $after = $fresh ? $this->safeAttributes($fresh->only($fresh->getFillable())) : null;
            } catch (Throwable) {
                $after = null;
            }
        } elseif (! $model && method_exists($response, 'getData')) {
            $body = $response->getData(true);
            $payload = $body['data'] ?? $body;
            if (is_array($payload)) {
                $after = $this->safeAttributes($payload);
                $subjectId = $payload['id'] ?? null;
            }
        }
        if ($isSettings) $after = $this->safeAttributes(WorkshopSetting::allWithDefaults());

        $subjectType = $model ? class_basename($model) : class_basename((string) optional($route)->getControllerClass());
        if (! $model && $subjectType === 'WorkflowSupportController') {
            $uri = str_replace(['api/', '{', '}'], '', (string) optional($route)->uri());
            $subjectType = str_replace(' ', '', ucwords(str_replace(['-', '/'], ' ', $uri)));
        }
        $verb = str_contains($request->path(), '/reverse') ? 'reversed' : match ($request->method()) {
            'POST' => 'created', 'DELETE' => 'deleted', default => 'updated',
        };
        $changedFields = $request->method() === 'DELETE'
            ? []
            : array_values(array_diff(array_keys($request->except('_token')), ['password', 'token', 'secret', 'card_number', 'card_cvv']));
        if ($changedFields === [] && is_array($after)) $changedFields = array_values(array_keys($after));

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $verb.' '.str_replace('Controller', '', $subjectType),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId !== null ? (string) $subjectId : null,
            'details' => ['status' => $response->getStatusCode(), 'before' => $before, 'after' => $after, 'changed_fields' => $changedFields],
            'ip_address' => $request->ip(),
        ]);
        return $response;
    }

    private function safeAttributes(array $attributes): array
    {
        foreach ($attributes as $key => $value) {
            if (preg_match('/password|token|secret|cvv|card_number/i', (string) $key)) {
                unset($attributes[$key]);
            } elseif (is_array($value)) {
                $attributes[$key] = $this->safeAttributes($value);
            }
        }
        return $attributes;
    }
}
