<?php

namespace App\Console\Commands;

use App\Services\ShipDeadline;
use Illuminate\Console\Command;

/**
 * Hitung ulang batas kirim order import BigSeller yang belum dikirim memakai aturan jam potong saat ini.
 * Juga dijalankan sekali oleh migrasi perbaikan batas kirim.
 */
class RecalculateShipDeadlines extends Command
{
    protected $signature = 'wms:hitung-ulang-batas-kirim {--coba : Hanya tampilkan jumlahnya, tidak mengubah data}';

    protected $description = 'Hitung ulang batas kirim order import BigSeller yang belum dikirim';

    public function handle(): int
    {
        $result = ShipDeadline::recalculateImported((bool) $this->option('coba'));
        $this->info(sprintf(
            '%d order diperiksa, %d batas kirim %s, %d dilewati karena waktu pesanannya tidak tercatat.',
            $result['checked'], $result['changed'], $this->option('coba') ? 'akan diubah' : 'diperbaiki', $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
