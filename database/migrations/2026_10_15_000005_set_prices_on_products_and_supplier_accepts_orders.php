<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The manager sets each product's price; orders copy it, suppliers accept or decline.
        Schema::table('products', fn (Blueprint $table) => $table->renameColumn('selling_price', 'unit_price'));
        Schema::table('supplier_orders', fn (Blueprint $table) => $table->renameColumn('quoted_at', 'responded_at'));
        // Quotes no longer exist: a quoted order goes back to waiting for the supplier's answer.
        DB::table('supplier_orders')->where('status', 'quoted')->update(['status' => 'requested', 'responded_at' => null]);
        // Unanswered requests without prices take the product's current price.
        $unpriced = DB::table('supplier_order_items')->whereNull('unit_cost')->get(['id', 'product_id']);
        foreach ($unpriced as $item) {
            DB::table('supplier_order_items')->where('id', $item->id)
                ->update(['unit_cost' => DB::table('products')->where('id', $item->product_id)->value('unit_price') ?? 0]);
        }
    }

    public function down(): void
    {
        Schema::table('supplier_orders', fn (Blueprint $table) => $table->renameColumn('responded_at', 'quoted_at'));
        Schema::table('products', fn (Blueprint $table) => $table->renameColumn('unit_price', 'selling_price'));
    }
};
