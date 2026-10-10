<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierOrderItem extends Model
{
    protected $fillable = ['supplier_order_id', 'product_id', 'quantity', 'received_quantity', 'unit_cost'];
    protected function casts(): array { return ['quantity' => 'integer', 'received_quantity' => 'integer', 'unit_cost' => 'decimal:2']; }
    public function order() { return $this->belongsTo(SupplierOrder::class, 'supplier_order_id'); }
    public function product() { return $this->belongsTo(Product::class); }
}
