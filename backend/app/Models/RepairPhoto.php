<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepairPhoto extends Model
{
    protected $fillable = ['repair_order_id', 'user_id', 'path', 'caption'];
    public function repairOrder() { return $this->belongsTo(RepairOrder::class); }
    public function user() { return $this->belongsTo(User::class); }
}
