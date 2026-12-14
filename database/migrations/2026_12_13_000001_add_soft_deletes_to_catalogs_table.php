<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EO boleh menghapus item/tiket yang salah input. Baris tidak benar-benar dibuang (soft delete)
 * karena order_items dan catalog_stock_movements merujuknya lewat FK RESTRICT: riwayat pesanan
 * dan audit stok harus tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogs', function (Blueprint $table): void {
            $table->softDeletes('deleted_at', 6);
        });
    }

    public function down(): void
    {
        Schema::table('catalogs', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
