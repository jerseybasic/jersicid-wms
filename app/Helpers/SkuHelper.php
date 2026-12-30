<?php

namespace App\Helpers;

class SkuHelper
{
    public static function toShort(string $sku): string
    {
        $parts = explode('-', $sku);

        if (count($parts) >= 2) {
            return implode('-', array_slice($parts, 0, -1));
        }

        return $sku;
    }

    public static function toLong(string $sku, string $color): string
    {
        return $sku . '-' . \Illuminate\Support\Str::slug($color);
    }
}
