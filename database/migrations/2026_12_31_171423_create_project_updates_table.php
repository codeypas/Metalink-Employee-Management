<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily updates from project members, and the progress they report.
     */
    public function up(): void
    {
        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('update_date');
            $table->text('summary');
            $table->decimal('hours', 4, 2)->nullable();
            $table->unsignedTinyInteger('progress')->nullable();
            $table->string('status')->nullable();
            $table->text('blockers')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'user_id', 'update_date']);
            $table->index(['project_id', 'update_date']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedTinyInteger('reported_progress')->nullable()->after('priority');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('reported_progress');
        });

        Schema::dropIfExists('project_updates');
    }
};
