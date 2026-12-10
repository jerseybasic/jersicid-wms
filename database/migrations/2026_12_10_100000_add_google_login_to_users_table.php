<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login dengan Google:
 * - google_id: ID akun Google yang tertaut (diisi saat pertama kali masuk lewat Google).
 * - status MENUNGGU: daftar sendiri lewat Google, belum disetujui Owner/Supervisor.
 * - status DITOLAK: pendaftaran ditolak; tidak bisa masuk dan tidak bisa mendaftar ulang dengan email yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
            $table->enum('status', ['AKTIF', 'NONAKTIF', 'MENUNGGU', 'DITOLAK'])->default('AKTIF')->change();
        });
    }

    public function down(): void
    {
        // Pendaftar yang belum disetujui tidak punya tempat di enum lama
        DB::table('users')->whereIn('status', ['MENUNGGU', 'DITOLAK'])->update(['status' => 'NONAKTIF']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn('google_id');
            $table->enum('status', ['AKTIF', 'NONAKTIF'])->default('AKTIF')->change();
        });
    }
};
