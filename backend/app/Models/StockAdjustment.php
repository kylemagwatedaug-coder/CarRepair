<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    protected $fillable = [
        'part_id',
        'adjusted_by',
        'change',
        'previous_qty',
        'new_qty',
        'reason',
        'adjusted_at',
    ];

    protected $casts = [
        'change' => 'integer',
        'previous_qty' => 'integer',
        'new_qty' => 'integer',
        'adjusted_at' => 'datetime',
    ];

    public function part()
    {
        return $this->belongsTo(Part::class);
    }

    public function adjustedByUser()
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
}
