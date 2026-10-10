<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['name', 'sku', 'category', 'description', 'selling_price', 'image_path', 'status'];
    public function stock() { return $this->hasOne(Stock::class); }
    public function suppliers() { return $this->belongsToMany(Supplier::class)->withPivot('unit_cost', 'minimum_order_quantity', 'lead_time_days', 'supplier_sku')->withTimestamps(); }
    public function orderItems() { return $this->hasMany(SupplierOrderItem::class); }
}
