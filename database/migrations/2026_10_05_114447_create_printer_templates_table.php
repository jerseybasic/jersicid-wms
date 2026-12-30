<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->enum('type', [
                'SKU_LABEL',
                'SHIPPING_LABEL',
                'BIN_LABEL',
                'PO_LABEL',
                'CUSTOM'
            ]);
            $table->text('zpl_code');
            $table->integer('width_mm')->default(100);
            $table->integer('height_mm')->default(50);
            $table->integer('dpi')->default(203);
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_templates');
    }
};
