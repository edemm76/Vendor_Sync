<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicatesExist = DB::table('users')
            ->select('supplier_id')
            ->whereNotNull('supplier_id')
            ->groupBy('supplier_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicatesExist) {
            throw new RuntimeException('Multiple login accounts are linked to a supplier. Resolve those accounts before running this migration.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('supplier_id', 'users_supplier_id_unique');
        });
    }

    public function down(): void
    {
        // MySQL can replace the foreign key's implicit index with the unique index.
        $hasForeignKeyIndex = collect(Schema::getIndexes('users'))->contains(
            fn (array $index) => $index['name'] !== 'users_supplier_id_unique'
                && ($index['columns'][0] ?? null) === 'supplier_id'
        );
        if (!$hasForeignKeyIndex) {
            Schema::table('users', fn (Blueprint $table) => $table->index('supplier_id'));
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropUnique('users_supplier_id_unique'));
    }
};
