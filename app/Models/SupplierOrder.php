<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierOrder extends Model
{
    protected $fillable = ['order_number', 'supplier_id', 'created_by', 'order_date', 'expected_delivery_date', 'received_at', 'responded_at', 'status', 'notes', 'supplier_note', 'cancel_reason', 'cancelled_by'];
    protected function casts(): array { return ['order_date' => 'date', 'expected_delivery_date' => 'date', 'received_at' => 'datetime', 'responded_at' => 'datetime']; }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function canceller() { return $this->belongsTo(User::class, 'cancelled_by'); }
    public function items() { return $this->hasMany(SupplierOrderItem::class); }
    public function getTotalAttribute(): float { return (float) $this->items->sum(fn ($item) => $item->quantity * $item->unit_cost); }
    public function getAwaitingDeliveryAttribute(): bool { return in_array($this->status, ['ordered', 'partially_received'], true); }
    public function getCanBeCancelledAttribute(): bool { return in_array($this->status, ['requested', 'ordered'], true) && $this->items->sum('received_quantity') === 0; }
    // Once the supplier has answered (accepted or declined), the order is kept as history and cannot be deleted.
    public function getCanBeDeletedAttribute(): bool
    {
        if ($this->responded_at !== null || $this->items->sum('received_quantity') > 0) return false;
        return in_array($this->status, ['requested', 'cancelled'], true);
    }
}
