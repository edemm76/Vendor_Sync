<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Roles: manager (prices, catalogue, suppliers), staff (stock and ordering), supplier (quotes its own orders).
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('staff')->index()->after('email');
            $table->foreignId('supplier_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });
        // Everyone who already had an account ran the whole store, so keep their access.
        DB::table('users')->update(['role' => 'manager']);

        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 30)->nullable()->after('category');
        });

        // Orders now start as a request that the supplier prices.
        Schema::table('supplier_orders', function (Blueprint $table) {
            $table->string('status', 30)->default('requested')->change();
            $table->timestamp('quoted_at')->nullable()->after('received_at');
            $table->text('supplier_note')->nullable()->after('notes');
            $table->text('cancel_reason')->nullable()->after('supplier_note');
            $table->foreignId('cancelled_by')->nullable()->after('cancel_reason')->constrained('users')->nullOnDelete();
        });
        Schema::table('supplier_order_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 12, 2)->nullable()->change();
        });
        // Old drafts already carry prices, so they are waiting for the cafe's decision.
        DB::table('supplier_orders')->where('status', 'draft')->update(['status' => 'quoted', 'quoted_at' => now()]);
    }

    public function down(): void
    {
        DB::table('supplier_orders')->whereIn('status', ['requested', 'quoted'])->update(['status' => 'draft']);
        DB::table('supplier_order_items')->whereNull('unit_cost')->update(['unit_cost' => 0]);
        Schema::table('supplier_order_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 12, 2)->nullable(false)->change();
        });
        // One change per call: SQLite rebuilds the table for each.
        Schema::table('supplier_orders', fn (Blueprint $table) => $table->dropForeign(['cancelled_by']));
        Schema::table('supplier_orders', fn (Blueprint $table) => $table->dropColumn(['cancelled_by', 'quoted_at', 'supplier_note', 'cancel_reason']));
        Schema::table('supplier_orders', fn (Blueprint $table) => $table->enum('status', ['draft', 'ordered', 'partially_received', 'received', 'cancelled'])->default('draft')->change());
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('unit'));
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['supplier_id']));
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['role']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['supplier_id', 'role']));
    }
};
