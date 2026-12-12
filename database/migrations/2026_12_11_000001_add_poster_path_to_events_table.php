<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Poster event (opsional). Hanya menyimpan path file di disk "public"; aditif, tidak menghapus apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'poster_path')) {
            Schema::table('events', function (Blueprint $table): void {
                $table->string('poster_path', 255)->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('events', 'poster_path')) {
            Schema::table('events', function (Blueprint $table): void {
                $table->dropColumn('poster_path');
            });
        }
    }
};
