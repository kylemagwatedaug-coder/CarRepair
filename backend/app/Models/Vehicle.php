<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    protected $fillable = ['customer_id', 'plate_no', 'vin', 'make', 'model', 'year', 'mileage', 'vehicle_type'];

    protected $casts = [
        'year' => 'integer',
        'mileage' => 'integer',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function repairOrders()
    {
        return $this->hasMany(RepairOrder::class);
    }
}
