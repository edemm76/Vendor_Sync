<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = ['stock_id', 'supplier_order_item_id', 'created_by', 'type', 'quantity_change', 'quantity_before', 'quantity_after', 'reason'];
    public function stock()
    {
        return $this->belongsTo(Stock::class);
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function orderItem()
    {
        return $this->belongsTo(SupplierOrderItem::class, 'supplier_order_item_id');
    }
}
