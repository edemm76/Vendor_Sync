<?php

namespace App\Services;

use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function adjust(Stock $stock, int $quantity, int $expected, string $reason, int $userId): void
    {
        DB::transaction(function () use ($stock, $quantity, $expected, $reason, $userId) {
            $locked = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            if ($locked->quantity !== $expected) {
                throw ValidationException::withMessages(['quantity' => 'Stock changed since you opened this page. Reload before adjusting.']);
            }
            $this->record($locked, $quantity, 'adjustment', $reason, $userId);
        }, 3);
    }

    // Caller must hold a row lock inside a database transaction.
    public function record(Stock $stock, int $quantity, string $type, string $reason, int $userId, ?int $itemId = null): void
    {
        if ($quantity < 0 || $quantity > 1000000) {
            throw ValidationException::withMessages(['quantity' => 'Stock must be between 0 and 1,000,000 units.']);
        }
        $before = $stock->quantity;
        if ($before === $quantity) return;
        StockMovement::create([
            'stock_id' => $stock->id, 'created_by' => $userId,
            'supplier_order_item_id' => $itemId, 'type' => $type,
            'quantity_change' => $quantity - $before, 'quantity_before' => $before,
            'quantity_after' => $quantity, 'reason' => $reason,
        ]);
        $stock->update(['quantity' => $quantity]);
    }
}
