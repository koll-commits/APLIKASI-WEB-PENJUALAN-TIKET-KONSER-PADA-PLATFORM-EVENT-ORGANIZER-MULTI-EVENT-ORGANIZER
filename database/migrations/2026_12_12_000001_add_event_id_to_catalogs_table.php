<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tiket/item katalog kini dimiliki satu event (events.id) milik EO yang sama.
 * - event_id nullable agar data lama (tanpa event) tetap valid.
 * - Composite FK (tenant_id, event_id) -> events(tenant_id, id): DB menolak item yang menunjuk
 *   event milik EO lain (pola isolasi yang sama dengan category_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'events_tenant_id_id_unique'); // target composite FK
        });

        Schema::table('catalogs', function (Blueprint $table): void {
            $table->unsignedBigInteger('event_id')->nullable()->after('category_id');
            $table->index(['tenant_id', 'event_id'], 'catalogs_tenant_event_index');
            $table->foreign(['tenant_id', 'event_id'], 'catalogs_tenant_event_foreign')
                ->references(['tenant_id', 'id'])->on('events')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('catalogs', function (Blueprint $table): void {
            $table->dropForeign('catalogs_tenant_event_foreign');
            $table->dropIndex('catalogs_tenant_event_index');
            $table->dropColumn('event_id');
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->dropUnique('events_tenant_id_id_unique');
        });
    }
};
