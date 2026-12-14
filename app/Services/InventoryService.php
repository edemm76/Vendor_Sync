<?php

namespace App\Services;

use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function stockIn(Stock $stock, mixed $quantity, string $reason, int $userId): void
    {
        $this->transact($stock, $quantity, 'stock_in', $reason, $userId);
    }

    public function stockOut(Stock $stock, mixed $quantity, string $reason, int $userId): void
    {
        $this->transact($stock, $quantity, 'stock_out', $reason, $userId);
    }

    private function transact(Stock $stock, mixed $quantity, string $type, string $reason, int $userId): void
    {
        DB::transaction(function () use ($stock, $quantity, $type, $reason, $userId) {
            $locked = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $this->changeLocked($locked, $quantity, $type, $reason, $userId);
        }, 3);
    }

    // The receipt caller owns the transaction and holds the stock row lock.
    public function receiveLocked(Stock $stock, mixed $quantity, string $reason, int $userId, int $itemId): void
    {
        $this->changeLocked($stock, $quantity, 'order_received', $reason, $userId, $itemId);
    }

    private function changeLocked(Stock $stock, mixed $quantity, string $type, string $reason, int $userId, ?int $itemId = null): void
    {
        if (!is_int($quantity) || $quantity < 1 || $quantity > 1000000) {
            throw ValidationException::withMessages(['quantity' => 'Transaction quantity must be a whole number between 1 and 1,000,000 units.']);
        }
        if ($type === 'stock_out' && $quantity > $stock->quantity) {
            throw ValidationException::withMessages(['quantity' => 'Insufficient stock for this withdrawal.']);
        }
        $after = $stock->quantity + ($type === 'stock_out' ? -$quantity : $quantity);
        $this->record($stock, $after, $type, $reason, $userId, $itemId);
    }

    public function adjust(Stock $stock, int $quantity, int $expected, string $reason, int $userId, array $settings = []): void
    {
        DB::transaction(function () use ($stock, $quantity, $expected, $reason, $userId, $settings) {
            $locked = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            if ($locked->quantity !== $expected) {
                throw ValidationException::withMessages(['quantity' => 'Stock changed since you opened this page. Reload before adjusting.']);
            }
            $this->record($locked, $quantity, 'adjustment', $reason, $userId);
            if ($settings !== []) $locked->update($settings);
        }, 3);
    }

    // Caller must hold a row lock inside a database transaction.
    public function record(Stock $stock, int $quantity, string $type, string $reason, int $userId, ?int $itemId = null): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Stock movements require an active database transaction.');
        }
        if ($quantity < 0 || $quantity > 1000000) {
            throw ValidationException::withMessages(['quantity' => 'Stock must be between 0 and 1,000,000 units.']);
        }
        $before = $stock->quantity;
        if ($before === $quantity) return;
        $stock->update(['quantity' => $quantity]);
        StockMovement::create([
            'stock_id' => $stock->id, 'created_by' => $userId,
            'supplier_order_item_id' => $itemId, 'type' => $type,
            'quantity_change' => $quantity - $before, 'quantity_before' => $before,
            'quantity_after' => $quantity, 'reason' => $reason,
        ]);
    }
}
