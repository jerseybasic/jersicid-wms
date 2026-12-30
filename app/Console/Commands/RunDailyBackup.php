<?php

namespace App\Console\Commands;

use App\Services\DailyBackup;
use Illuminate\Console\Command;

class RunDailyBackup extends Command
{
    protected $signature = 'wms:backup-harian';

    protected $description = 'Backup database harian jika sudah waktunya dan belum berhasil hari ini';

    public function handle(): int
    {
        $result = DailyBackup::runDue('cron');
        $this->line($result ?? 'Belum waktunya, atau backup hari ini sudah berhasil.');

        return $result !== null && str_starts_with($result, 'Gagal') ? self::FAILURE : self::SUCCESS;
    }
}
