<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remember which "you forgot to clock in / out" reminders were sent, so each goes out once.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->timestamp('clock_in_reminded_at')->nullable();
        });

        Schema::table('attendance_days', function (Blueprint $table) {
            $table->timestamp('clock_out_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('clock_in_reminded_at');
        });

        Schema::table('attendance_days', function (Blueprint $table) {
            $table->dropColumn('clock_out_reminded_at');
        });
    }
};
