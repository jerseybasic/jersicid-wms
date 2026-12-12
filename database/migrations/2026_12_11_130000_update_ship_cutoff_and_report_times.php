<?php

use App\Models\SystemSetting;
use App\Services\ShipDeadline;
use Illuminate\Database\Migrations\Migration;

/**
 * Jam batas kirim baru: Senin–Jumat 17.00, Sabtu 15.00 (Minggu libur).
 * Laporan kiriman harian WhatsApp: Senin–Jumat 16.45, Sabtu 14.45.
 * Lalu batas kirim order import BigSeller yang belum dikirim dihitung ulang dengan aturan baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        SystemSetting::set('ship_cutoff_hour', '17', 'ORDER', 'Jam potong Senin–Jumat: order masuk sebelum jam ini harus dikirim hari itu juga');
        SystemSetting::set('ship_cutoff_hour_saturday', '15', 'ORDER', 'Jam potong hari Sabtu: order masuk sebelum jam ini harus dikirim hari itu juga');
        SystemSetting::set('ship_on_sunday', '0', 'ORDER', 'Gudang mengirim di hari Minggu (jika tidak, order Sabtu sore dan Minggu jatuh tempo Senin)');
        SystemSetting::set('daily_report_time', '16:45', 'NOTIFICATION', 'Jam kirim laporan kiriman harian Senin–Jumat (HH:MM)');
        SystemSetting::set('daily_report_time_saturday', '14:45', 'NOTIFICATION', 'Jam kirim laporan kiriman harian hari Sabtu (HH:MM)');
        app()->forgetInstance(SystemSetting::MEMO);

        ShipDeadline::recalculateImported();
    }

    public function down(): void
    {
        // Jam lama tidak dikembalikan; ubah lewat Pengaturan bila perlu.
    }
};
