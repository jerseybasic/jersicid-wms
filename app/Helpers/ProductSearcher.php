<?php

namespace App\Helpers;

use App\Models\ProductVariant;
use Illuminate\Support\Collection;

class ProductSearcher
{
    public static function search(string $query, int $limit = 10): Collection
    {
        $query = trim($query);

        if (empty($query)) {
            return collect();
        }

        $bySku = ProductVariant::with('product')
            ->where('sku', 'LIKE', "%{$query}%")
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->limit($limit)
            ->get();

        $byName = ProductVariant::with('product')
            ->whereHas('product', function ($q) use ($query) {
                $q->where('name', 'LIKE', "%{$query}%");
            })
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->limit($limit)
            ->get();

        $merged = $bySku->merge($byName)->unique('id')->values();

        return $merged->sortByDesc(function ($variant) use ($query) {
            $exactSku = strtolower($variant->sku) === strtolower($query);
            $exactName = strtolower($variant->product->name) === strtolower($query);
            return ($exactSku || $exactName) ? 1 : 0;
        })->values();
    }

    public static function findBySku(string $sku): ?ProductVariant
    {
        return ProductVariant::with('product')
            ->where('sku', $sku)
            ->where('is_active', true)
            ->first();
    }
}
