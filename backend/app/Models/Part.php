<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Part extends Model
{
    protected $fillable = ['supplier_id', 'sku', 'name', 'stock_qty', 'reorder_level', 'unit_cost', 'unit_price'];

    protected $casts = [
        'stock_qty' => 'integer',
        'reorder_level' => 'integer',
        'unit_cost' => 'decimal:2',
        'unit_price' => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function repairOrders()
    {
        return $this->belongsToMany(RepairOrder::class, 'repair_order_parts')
            ->withPivot(['quantity', 'unit_price'])
            ->withTimestamps();
    }

    public function stockAdjustments()
    {
        return $this->hasMany(StockAdjustment::class)->latest('adjusted_at')->latest('id');
    }
}
