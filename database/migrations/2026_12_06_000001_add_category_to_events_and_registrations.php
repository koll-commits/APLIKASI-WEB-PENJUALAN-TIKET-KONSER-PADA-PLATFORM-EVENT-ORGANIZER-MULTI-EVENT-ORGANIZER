<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran EO kini hanya data tenant + kategori event pilihan. Admin yang menetapkan event-nya
 * (lihat ApproveTenantRegistration). Kategori disimpan di pendaftaran dan di event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_registrations', function (Blueprint $table): void {
            if (! Schema::hasColumn('tenant_registrations', 'event_category')) {
                $table->string('event_category', 30)->nullable()->after('registration_type');
            }
        });

        Schema::table('events', function (Blueprint $table): void {
            if (! Schema::hasColumn('events', 'category')) {
                $table->string('category', 30)->nullable()->after('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            if (Schema::hasColumn('events', 'category')) {
                $table->dropColumn('category');
            }
        });

        Schema::table('tenant_registrations', function (Blueprint $table): void {
            if (Schema::hasColumn('tenant_registrations', 'event_category')) {
                $table->dropColumn('event_category');
            }
        });
    }
};
