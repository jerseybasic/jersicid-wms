<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('wms:backup-harian')->everyTenMinutes()->withoutOverlapping(60);
Schedule::command('wms:jadwal-whatsapp')->everyMinute()->withoutOverlapping(5);

Schedule::command('wms:selesaikan-order')->hourlyAt(5)->withoutOverlapping(30);
