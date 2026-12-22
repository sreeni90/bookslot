<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('timezone', 64);
            $table->json('weekly_hours');
            $table->unsignedBigInteger('schedule_version')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('booking_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);
            $table->string('name', 100);
            $table->unsignedSmallInteger('duration');
            $table->unsignedSmallInteger('buffer_before');
            $table->unsignedSmallInteger('buffer_after');
            $table->unsignedSmallInteger('notice_hours');
            $table->unsignedSmallInteger('cutoff_hours');
            $table->unsignedSmallInteger('horizon_days');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['workspace_id', 'slug']);
        });

        Schema::create('booking_service_staff', function (Blueprint $table) {
            $table->foreignId('booking_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_staff_id')->constrained('booking_staff')->cascadeOnDelete();
            $table->primary(['booking_service_id', 'booking_staff_id']);
        });

        Schema::create('booking_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_staff_id')->constrained('booking_staff')->cascadeOnDelete();
            $table->date('local_date');
            $table->timestamps();
            $table->unique(['booking_staff_id', 'local_date']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_staff_id')->constrained('booking_staff')->cascadeOnDelete();
            $table->uuid('reference')->unique();
            $table->string('guest_name', 100);
            $table->string('guest_email', 254);
            $table->string('guest_timezone', 64);
            $table->bigInteger('starts_at');
            $table->bigInteger('ends_at');
            $table->bigInteger('busy_from');
            $table->bigInteger('busy_until');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('reminder_revision')->default(0);
            $table->timestamp('cancelled_at')->nullable();
            $table->char('request_key', 64);
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamps();
            $table->unique(['workspace_id', 'request_key']);
            $table->index(['booking_staff_id', 'cancelled_at', 'busy_from', 'busy_until'], 'bookings_staff_occupancy');
            $table->index(['workspace_id', 'starts_at']);
            $table->index(['cancelled_at', 'starts_at']);
        });
    }

    public function down(): void
    {
        foreach (['bookings', 'booking_closures', 'booking_service_staff', 'booking_services', 'booking_staff'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
