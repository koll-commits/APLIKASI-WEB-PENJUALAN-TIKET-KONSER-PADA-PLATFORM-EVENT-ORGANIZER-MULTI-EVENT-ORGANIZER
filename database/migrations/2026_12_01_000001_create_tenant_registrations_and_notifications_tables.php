<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('tenant_registrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('display_name', 120);
            $table->string('code', 30);
            $table->string('slug', 100);
            $table->string('pic_name', 120);
            $table->string('pic_email', 255);
            $table->string('bank_code', 20)->nullable();
            $table->string('account_holder', 120)->nullable();
            $table->text('account_number_cipher')->nullable();
            $table->string('account_last4', 4)->nullable();
            $table->string('registration_type', 20)->default('new_event'); // new_event|existing_event
            $table->string('event_name', 150)->nullable();
            $table->string('event_venue', 150)->nullable();
            $table->string('event_city', 80)->nullable();
            $table->dateTime('event_starts_at')->nullable();
            $table->dateTime('event_ends_at')->nullable();
            $table->text('event_description')->nullable();
            $table->string('status', 20)->default('pending'); // pending|approved|rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at', 6)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps(6);

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_registrations');
        Schema::dropIfExists('notifications');
    }
};

