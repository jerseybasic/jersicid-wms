<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barcode_scans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->onDelete('cascade');
            $table->string('sku');
            $table->string('bin_code')->nullable();
            $table->enum('scan_type', [
                'INBOUND',
                'OUTBOUND',
                'PICKING',
                'PACKING',
                'OPNAME',
                'TRANSFER',
                'QC_CHECK',
                'RETURN_IN',
                'RETURN_OUT'
            ]);
            $table->integer('qty')->default(1);
            $table->string('reference_no')->nullable();
            $table->enum('status', ['SUCCESS', 'FAILED', 'WARNING'])->default('SUCCESS');
            $table->text('message')->nullable();
            $table->text('notes')->nullable();
            $table->string('scanner_device')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();

            $table->index(['sku', 'scan_type']);
            $table->index('user_id');
            $table->index('reference_no');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barcode_scans');
    }
};
