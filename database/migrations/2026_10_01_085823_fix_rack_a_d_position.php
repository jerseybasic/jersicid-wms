<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('warehouse_racks')->where('code', 'A')->update(['position_x' => 3]);
        DB::table('warehouse_racks')->where('code', 'B')->update(['position_x' => 2]);
        DB::table('warehouse_racks')->where('code', 'C')->update(['position_x' => 1]);
        DB::table('warehouse_racks')->where('code', 'D')->update(['position_x' => 0]);
    }

    public function down(): void
    {
        DB::table('warehouse_racks')->where('code', 'A')->update(['position_x' => 0]);
        DB::table('warehouse_racks')->where('code', 'B')->update(['position_x' => 1]);
        DB::table('warehouse_racks')->where('code', 'C')->update(['position_x' => 2]);
        DB::table('warehouse_racks')->where('code', 'D')->update(['position_x' => 3]);
    }
};
