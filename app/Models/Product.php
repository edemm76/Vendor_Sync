<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['name', 'sku', 'category', 'unit', 'description', 'unit_price', 'image_path', 'status'];
    // Maintain Data Integrity: read the price back exactly as stored (2 decimal places).
    protected function casts(): array { return ['unit_price' => 'decimal:2']; }
    public const CATEGORIES = ['Coffee Beans & Tea', 'Milk & Dairy', 'Syrups, Sauces & Powders', 'Bakery & Desserts', 'Food Ingredients', 'Cups, Lids & Packaging', 'Cleaning & Hygiene', 'Equipment & Spare Parts', 'Other'];
    public const UNITS = ['kg', 'g', 'litre', 'ml', 'bottle', 'pack', 'box', 'bag', 'carton', 'piece'];
    public function stock() { return $this->hasOne(Stock::class); }
    public function suppliers() { return $this->belongsToMany(Supplier::class)->withPivot('unit_cost', 'minimum_order_quantity', 'lead_time_days', 'supplier_sku')->withTimestamps(); }
    public function orderItems() { return $this->hasMany(SupplierOrderItem::class); }
}
