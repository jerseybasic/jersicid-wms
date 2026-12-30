<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('warehouse_racks');

        Schema::create('warehouse_racks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 10);
            $table->integer('aisle_number')->nullable();
            $table->integer('position_x')->default(0);
            $table->integer('position_y')->default(0);
            $table->integer('rows_count')->default(4);
            $table->boolean('is_top_row')->default(false);
            $table->string('color', 20)->default('GRAY');

            $table->timestamps();

            $table->unique('code', 'warehouse_racks_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_racks');
    }
};
