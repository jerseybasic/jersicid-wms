<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WarehouseRack extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'code',
        'aisle_number',
        'color',
        'rows_count',
        'position_x',
        'position_y',
        'is_top_row',
        'status'
    ];

    protected $casts = [
        'is_top_row' => 'boolean',
        'position_x' => 'integer',
        'position_y' => 'integer',
        'rows_count' => 'integer',
        'aisle_number' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    public function rowRules()
    {
        return $this->hasMany(RackRowRule::class, 'warehouse_rack_id')->orderBy('row_index');
    }

    public static function normalizeBin(?string $binCode): string
    {
        $bin = strtoupper(preg_replace('/\s+/', '', (string) $binCode));

        if (preg_match('/^([A-Z][A-Z0-9]*)-(\d{1,2})-(\d{1,2})$/', $bin, $m) && $m[1] !== 'RAK') {
            return sprintf('%s-%02d-%02d', $m[1], $m[2], $m[3]);
        }

        return $bin;
    }

    public static function codeFromBin(?string $binCode): ?string
    {
        $bin = strtoupper(trim((string) $binCode));
        if ($bin === '') {
            return null;
        }

        if (str_starts_with($bin, 'RAK-')) {
            $bin = substr($bin, 4);
        }

        $code = explode('-', $bin)[0];

        return $code === '' ? null : $code;
    }

    public static function isKnownBin(?string $code): bool
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return false;
        }

        return StockActive::where('bin_code', $code)->exists()
            || static::where('code', static::codeFromBin($code))->exists();
    }
}
