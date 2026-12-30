<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restock_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('sku', 100);
            $table->string('bin_code', 50)->nullable();
            $table->unsignedInteger('qty');
            $table->unsignedInteger('qty_initial');
            $table->string('reason', 255)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['sku', 'qty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restock_items');
    }
};
