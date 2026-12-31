<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A "change" request asks the manager for new start and end times on the same shift.
     */
    public function up(): void
    {
        Schema::table('shift_swaps', function (Blueprint $table) {
            $table->dateTime('requested_starts_at')->nullable()->after('type');
            $table->dateTime('requested_ends_at')->nullable()->after('requested_starts_at');
            $table->index(['requester_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('shift_swaps', function (Blueprint $table) {
            $table->dropIndex(['requester_id', 'status']);
            $table->dropColumn(['requested_starts_at', 'requested_ends_at']);
        });
    }
};
