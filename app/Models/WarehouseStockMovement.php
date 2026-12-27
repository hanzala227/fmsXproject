<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class WarehouseStockMovement extends Model
{
    use BelongsToTenant;

    protected $table = 'warehouse_stock_movements';

    protected $fillable = [
        'company_id',
        'warehouse_id',
        'customer_id',
        'sku',
        'movement_type',
        'qty_in',
        'qty_out',
        'balance_after',
        'reference_type',
        'reference_id',
        'reference_no',
        'remark',
        'created_by',
    ];

    protected $casts = [
        'qty_in' => 'decimal:3',
        'qty_out' => 'decimal:3',
        'balance_after' => 'decimal:3',
    ];

    public function warehouse()
    {
        return $this->belongsTo(TradePartner::class, 'warehouse_id');
    }

    public function customer()
    {
        return $this->belongsTo(TradePartner::class, 'customer_id');
    }
}
