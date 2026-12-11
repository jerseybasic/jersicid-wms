<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paket yang masuk daftar serah terima lewat tombol "Tandai" (tanpa scan resi)
        Schema::table('courier_handover_items', function (Blueprint $table) {
            $table->boolean('is_manual')->default(false)->after('order_id');
        });
    }

    public function down(): void
    {
        Schema::table('courier_handover_items', function (Blueprint $table) {
            $table->dropColumn('is_manual');
        });
    }
};
