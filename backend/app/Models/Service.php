<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = ['name', 'labor_hours', 'base_price', 'description', 'is_active'];

    protected $casts = [
        'labor_hours' => 'decimal:2',
        'base_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function repairOrders()
    {
        return $this->belongsToMany(RepairOrder::class, 'repair_order_services')
            ->withPivot(['hours_billed', 'price'])
            ->withTimestamps();
    }
}
