<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WarehouseRack extends Model
{
    // ✅ FIX: Konfigurasi untuk UUID primary key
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

    // ✅ FIX: Auto-generate UUID saat create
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

    /**
     * Kode bin yang ditulis ulang ke satu bentuk: huruf besar, tanpa spasi, nomor baris dan kolom
     * dua digit. "a-1-1" dan "A-01-1" menjadi "A-01-01", supaya satu bin tidak tercatat dengan dua kode.
     * Bentuk lain (RAK-A-01, DEFAULT-01, GUDANG-UTAMA) tidak diubah selain huruf besar dan spasi.
     */
    public static function normalizeBin(?string $binCode): string
    {
        $bin = strtoupper(preg_replace('/\s+/', '', (string) $binCode));

        if (preg_match('/^([A-Z][A-Z0-9]*)-(\d{1,2})-(\d{1,2})$/', $bin, $m) && $m[1] !== 'RAK') {
            return sprintf('%s-%02d-%02d', $m[1], $m[2], $m[3]);
        }

        return $bin;
    }

    /**
     * Kode rak dari kode bin: "A-01-01" dan "RAK-A-01" masuk ke rak "A".
     */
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

    /**
     * True bila kode adalah bin yang sudah berisi stok, atau diawali kode rak yang terdaftar.
     */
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
