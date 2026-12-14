<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Abstract Common Services tactic (Functional Correctness).
 * All product search and filter rules live here, so every page that lists
 * products uses the same logic and gets the same result.
 */
class ProductService
{
    /** The category list shared by the product form and the category filter. */
    public const CATEGORIES = Product::CATEGORIES;

    /** Build the product query for the given filters: q (name or SKU), category, status. */
    public function query(array $filters = []): Builder
    {
        return Product::query()
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")))
            ->when($filters['category'] ?? null, fn (Builder $q, string $category) => $q->where('category', $category))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status));
    }

    /** Paginated product list used by the Products page. */
    public function search(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->query($filters)->with(['stock', 'suppliers'])->latest('id')->paginate($perPage)->withQueryString();
    }
}
