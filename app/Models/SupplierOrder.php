<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierOrder extends Model
{
    protected $fillable = ['order_number', 'supplier_id', 'created_by', 'order_date', 'expected_delivery_date', 'received_at', 'status', 'notes'];
    protected function casts(): array { return ['order_date' => 'date', 'expected_delivery_date' => 'date', 'received_at' => 'datetime']; }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function items() { return $this->hasMany(SupplierOrderItem::class); }
    public function getTotalAttribute(): float { return (float) $this->items->sum(fn ($item) => $item->quantity * $item->unit_cost); }
}
