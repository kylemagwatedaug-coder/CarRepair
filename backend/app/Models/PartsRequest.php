<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartsRequest extends Model
{
    protected $fillable = ['repair_order_id', 'part_id', 'requested_by', 'reviewed_by', 'quantity', 'status', 'note'];

    public function repairOrder() { return $this->belongsTo(RepairOrder::class); }
    public function part() { return $this->belongsTo(Part::class); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
