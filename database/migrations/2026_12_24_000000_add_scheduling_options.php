<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_services', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->unsignedInteger('terms_revision')->default(1);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('service_name', 100)->nullable();
            $table->unsignedSmallInteger('change_cutoff_hours')->nullable();
        });

        // Before service terms became editable, the service row held the name and cutoff.
        DB::table('bookings')->update([
            'service_name' => DB::table('booking_services')->select('name')
                ->whereColumn('booking_services.id', 'bookings.booking_service_id'),
            'change_cutoff_hours' => DB::table('booking_services')->select('cutoff_hours')
                ->whereColumn('booking_services.id', 'bookings.booking_service_id'),
        ]);

        Schema::create('booking_time_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_staff_id')->constrained('booking_staff')->cascadeOnDelete();
            $table->bigInteger('starts_at');
            $table->bigInteger('ends_at');
            $table->timestamps();
            $table->unique(['booking_staff_id', 'starts_at', 'ends_at'], 'staff_time_block_interval');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_time_blocks');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['service_name', 'change_cutoff_hours']);
        });
        Schema::table('booking_services', function (Blueprint $table) {
            $table->dropColumn(['description', 'terms_revision']);
        });
    }
};
