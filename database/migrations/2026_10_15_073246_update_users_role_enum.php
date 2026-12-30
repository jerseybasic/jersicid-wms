<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('OWNER', 'SUPERVISOR', 'ADMIN_GUDANG', 'STAFF_GUDANG') NOT NULL");

        DB::table('users')->whereIn('role', ['SUBLIM', 'KONVEKSI'])->update(['role' => 'STAFF_GUDANG']);
    }
};
