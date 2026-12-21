<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepairWorkSession extends Model
{
    protected $fillable = ['repair_order_id', 'user_id', 'started_at', 'ended_at', 'note'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function repairOrder() { return $this->belongsTo(RepairOrder::class); }
    public function user() { return $this->belongsTo(User::class); }
}
