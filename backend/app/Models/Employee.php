<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
