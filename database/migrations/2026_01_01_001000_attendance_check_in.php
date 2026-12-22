<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** QR / code check-in for attendance sessions. Only the check-in time and how it was taken are stored: no location or device data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->timestamp('checkin_opened_at')->nullable()->after('title');
            $table->timestamp('checkin_closes_at')->nullable()->after('checkin_opened_at');
            $table->unsignedSmallInteger('late_after')->default(15)->after('checkin_closes_at'); // minutes after check-in opens
            $table->string('checkin_secret', 64)->nullable()->after('late_after');
        });
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable()->after('note');
            $table->string('method', 10)->nullable()->after('checked_in_at'); // qr, code, manual
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', fn (Blueprint $table) => $table->dropColumn(['checked_in_at', 'method']));
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->dropColumn(['checkin_opened_at', 'checkin_closes_at', 'late_after', 'checkin_secret']));
    }
};
