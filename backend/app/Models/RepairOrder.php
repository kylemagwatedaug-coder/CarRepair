<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepairOrder extends Model
{
    public const STATUSES = [
        'Pending',
        'Confirmed',
        'Diagnosing',
        'Waiting Approval',
        'In Progress',
        'Quality Check',
        'Ready for Pickup',
        'Completed',
        'Cancelled',
    ];

    public const PRIORITIES = ['Low', 'Normal', 'High', 'Urgent'];

    protected $fillable = [
        'customer_id',
        'vehicle_id',
        'mechanic_id',
        'appointment_at',
        'source',
        'arrived_at',
        'estimated_completion_at',
        'walk_in_request_key',
        'confirmed_at',
        'checked_in_at',
        'opened_at',
        'closed_at',
        'checked_out_at',
        'status',
        'priority',
        'sms_status',
        'sms_sent_at',
        'email_status',
        'email_sent_at',
        'diagnosis',
        'vehicle_condition',
        'recommended_services',
        'inspection_checklist',
        'notes',
        'labor_total',
        'parts_total',
    ];

    protected $casts = [
        'appointment_at' => 'datetime',
        'arrived_at' => 'datetime',
        'estimated_completion_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'sms_sent_at' => 'datetime',
        'email_sent_at' => 'datetime',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'checked_out_at' => 'datetime',
        'labor_total' => 'decimal:2',
        'parts_total' => 'decimal:2',
        'inspection_checklist' => 'array',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function mechanic()
    {
        return $this->belongsTo(Employee::class, 'mechanic_id');
    }

    public function services()
    {
        return $this->belongsToMany(Service::class, 'repair_order_services')
            ->withPivot(['hours_billed', 'price'])
            ->withTimestamps();
    }

    public function parts()
    {
        return $this->belongsToMany(Part::class, 'repair_order_parts')
            ->withPivot(['quantity', 'unit_price'])
            ->withTimestamps();
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function photos()
    {
        return $this->hasMany(RepairPhoto::class);
    }
}
