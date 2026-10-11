<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    protected $fillable = ['product_id', 'quantity', 'reorder_level', 'target_stock', 'location'];
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'reorder_level' => 'integer', 'target_stock' => 'integer'];
    }
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
    public function getStatusAttribute(): string
    {
        return $this->quantity === 0 ? 'out' : ($this->quantity <= $this->reorder_level ? 'low' : 'in-stock');
    }
}
