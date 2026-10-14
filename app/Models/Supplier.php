<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = ['name', 'contact_person', 'email', 'phone', 'address', 'status', 'notes'];
    public function products() { return $this->belongsToMany(Product::class)->withPivot('unit_cost', 'minimum_order_quantity', 'lead_time_days', 'supplier_sku')->withTimestamps(); }
    public function orders() { return $this->hasMany(SupplierOrder::class); }
    // Every supplier signs in with one login to accept or decline the cafe's orders.
    public function account() { return $this->hasOne(User::class); }
}
