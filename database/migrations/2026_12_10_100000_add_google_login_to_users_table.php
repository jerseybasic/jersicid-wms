<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        DB::table('users')->whereIn('status', ['MENUNGGU', 'DITOLAK'])->update(['status' => 'NONAKTIF']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn('google_id');
            $table->enum('status', ['AKTIF', 'NONAKTIF'])->default('AKTIF')->change();
        });
    }
};
