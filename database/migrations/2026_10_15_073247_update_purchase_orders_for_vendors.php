<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('purchase_orders', 'supplier_id')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->string('supplier_id')->nullable();
            });
        }

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'vendor_id')) {
                $table->uuid('vendor_id')->nullable();
                $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('set null');
            }

            if (!Schema::hasColumn('purchase_orders', 'defect_count')) {
                $table->integer('defect_count')->default(0);
            }

            if (!Schema::hasColumn('purchase_orders', 'defect_notes')) {
                $table->text('defect_notes')->nullable();
            }

            if (!Schema::hasColumn('purchase_orders', 'ready_at')) {
                $table->timestamp('ready_at')->nullable();
            }
        });

        try {
            DB::statement("ALTER TABLE purchase_orders MODIFY COLUMN status ENUM('DRAFT', 'PENDING', 'APPROVED', 'IN_PRODUCTION', 'READY_FOR_PICKUP', 'RECEIVED', 'CANCELLED') NOT NULL DEFAULT 'DRAFT'");
        } catch (\Exception $e) {
            \Log::warning('Failed to update PO status enum: ' . $e->getMessage());
        }
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_orders', 'vendor_id')) {
                $table->dropForeign(['vendor_id']);
                $table->dropColumn('vendor_id');
            }

            if (Schema::hasColumn('purchase_orders', 'defect_count')) {
                $table->dropColumn('defect_count');
            }

            if (Schema::hasColumn('purchase_orders', 'defect_notes')) {
                $table->dropColumn('defect_notes');
            }

            if (Schema::hasColumn('purchase_orders', 'ready_at')) {
                $table->dropColumn('ready_at');
            }

            if (Schema::hasColumn('purchase_orders', 'supplier_id')) {
            }
        });
    }
};
