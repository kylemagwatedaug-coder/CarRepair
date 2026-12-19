<?php

namespace App\Models;

use App\Http\Requests\Api\BookAppointmentRequest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;

class Employee extends Model
{
    protected $fillable = ['user_id', 'full_name', 'phone', 'email', 'position', 'hire_date', 'status'];

    protected $casts = [
        'hire_date' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function repairOrders()
    {
        return $this->hasMany(RepairOrder::class, 'mechanic_id');
    }

    public function scopeMechanicsOnly(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('position', 'like', '%Mechanic%')
                ->orWhere('position', 'like', '%Technician%')
                ->orWhere('position', 'like', '%Specialist%')
                ->orWhere('position', 'like', '%Services%')
                ->orWhereHas('user', fn (Builder $u) => $u->where('role', 'mechanic'));
        });
    }

    public static function bookedIdsForSlot(?string $date, ?string $timeSlot): array
    {
        if (! $date || ! $timeSlot || ! in_array($timeSlot, BookAppointmentRequest::TIME_SLOTS, true)) {
            return [];
        }

        try {
            $slotAt = Carbon::parse("{$date} {$timeSlot}:00");
        } catch (Throwable) {
            return [];
        }

        return RepairOrder::query()
            ->where('appointment_at', $slotAt)
            ->whereNotNull('mechanic_id')
            ->whereNotIn('status', ['Cancelled', 'Completed'])
            ->pluck('mechanic_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function inProgressIdsForDate(?string $date): array
    {
        $targetDate = $date ?: now()->toDateString();
        if ($targetDate !== now()->toDateString()) {
            return [];
        }

        return RepairOrder::query()
            ->whereNotNull('mechanic_id')
            ->whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])
            ->pluck('mechanic_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function unavailableReason(array $slotBookedIds = [], array $inProgressIds = []): ?string
    {
        if ($this->status !== 'Active') {
            return 'Not Available (Inactive)';
        }
        if (in_array((int) $this->id, $slotBookedIds, true)) {
            return 'Not Available (Booked)';
        }
        if (in_array((int) $this->id, $inProgressIds, true)) {
            return 'Not Available (In Progress)';
        }

        return null;
    }

    public static function availabilityList(?string $date = null, ?string $timeSlot = null): Collection
    {
        $slotBookedIds = self::bookedIdsForSlot($date, $timeSlot);
        $inProgressIds = self::inProgressIdsForDate($date);

        return self::query()
            ->mechanicsOnly()
            ->orderBy('id')
            ->get(['id', 'full_name', 'position', 'status'])
            ->map(function (self $emp) use ($slotBookedIds, $inProgressIds) {
                $reason = $emp->unavailableReason($slotBookedIds, $inProgressIds);
                $available = $reason === null;

                return [
                    'id' => $emp->id,
                    'full_name' => $emp->full_name,
                    'position' => $emp->position,
                    'status' => $emp->status,
                    'available' => $available,
                    'availability_label' => $available ? 'Available' : $reason,
                ];
            })
            ->values();
    }
}
