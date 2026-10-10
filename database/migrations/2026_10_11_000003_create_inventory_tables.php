<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The initial SQL import may already contain these tables. Keep its data.
        if (!Schema::hasTable('suppliers')) Schema::create('suppliers', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('contact_person')->nullable();
            $table->string('email')->nullable(); $table->string('phone',40)->nullable();
            $table->text('address')->nullable(); $table->enum('status',['active','inactive'])->default('active');
            $table->text('notes')->nullable(); $table->timestamps(); $table->index('name');
        });
        if (!Schema::hasTable('products')) Schema::create('products', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('sku',100)->unique();
            $table->string('category',100)->index(); $table->text('description')->nullable();
            $table->decimal('selling_price',12,2)->default(0); $table->string('image_path')->nullable();
            $table->enum('status',['active','inactive'])->default('active'); $table->timestamps();
        });
        if (!Schema::hasTable('product_supplier')) Schema::create('product_supplier', function (Blueprint $table) {
            $table->id(); $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('supplier_sku',100)->nullable(); $table->decimal('unit_cost',12,2)->default(0);
            $table->unsignedInteger('minimum_order_quantity')->default(1); $table->unsignedInteger('lead_time_days')->default(0);
            $table->timestamps(); $table->unique(['product_id','supplier_id']);
        });
        if (!Schema::hasTable('stocks')) Schema::create('stocks', function (Blueprint $table) {
            $table->id(); $table->foreignId('product_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0); $table->unsignedInteger('reorder_level')->default(10);
            $table->unsignedInteger('target_stock')->default(30); $table->string('location')->nullable(); $table->timestamps();
        });
        if (!Schema::hasTable('supplier_orders')) Schema::create('supplier_orders', function (Blueprint $table) {
            $table->id(); $table->string('order_number',50)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('order_date'); $table->date('expected_delivery_date')->nullable(); $table->timestamp('received_at')->nullable();
            $table->enum('status',['draft','ordered','partially_received','received','cancelled'])->default('draft')->index();
            $table->text('notes')->nullable(); $table->timestamps();
        });
        if (!Schema::hasTable('supplier_order_items')) Schema::create('supplier_order_items', function (Blueprint $table) {
            $table->id(); $table->foreignId('supplier_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity'); $table->unsignedInteger('received_quantity')->default(0);
            $table->decimal('unit_cost',12,2); $table->timestamps(); $table->unique(['supplier_order_id','product_id']);
        });
        if (!Schema::hasTable('stock_movements')) Schema::create('stock_movements', function (Blueprint $table) {
            $table->id(); $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_order_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('type',['opening','stock_in','stock_out','adjustment','order_received']);
            $table->bigInteger('quantity_change'); $table->unsignedInteger('quantity_before'); $table->unsignedInteger('quantity_after');
            $table->string('reason'); $table->timestamps(); $table->index(['stock_id','created_at']);
        });
    }
    public function down(): void
    {
        foreach (['stock_movements','supplier_order_items','supplier_orders','stocks','product_supplier','products','suppliers'] as $table) Schema::dropIfExists($table);
    }
};
