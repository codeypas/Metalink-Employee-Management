<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('color', 7)->default('#063F46');
            $table->text('description')->nullable();
            $table->foreignId('head_user_id')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_code')->nullable()->unique()->after('id');
            $table->string('role')->default('employee')->index()->after('password');
            $table->foreignId('department_id')->nullable()->after('role')->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->after('department_id')->constrained('users')->nullOnDelete();
            $table->string('job_title')->nullable()->after('manager_id');
            $table->string('phone')->nullable()->after('job_title');
            $table->date('join_date')->nullable()->after('phone');
            $table->date('birth_date')->nullable()->after('join_date');
            $table->string('employment_type')->default('full_time')->after('birth_date');
            $table->decimal('hourly_rate', 10, 2)->default(0)->after('employment_type');
            $table->unsignedSmallInteger('contract_hours')->default(40)->after('hourly_rate');
            $table->string('status')->default('active')->index()->after('contract_hours');
            $table->string('avatar_path')->nullable()->after('status');
            $table->text('address')->nullable()->after('avatar_path');
            $table->string('emergency_contact')->nullable()->after('address');
            $table->timestamp('last_login_at')->nullable()->after('emergency_contact');
            $table->softDeletes();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('head_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign(['head_user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('manager_id');
            $table->dropSoftDeletes();
            $table->dropColumn([
                'employee_code', 'role', 'job_title', 'phone', 'join_date', 'birth_date', 'employment_type',
                'hourly_rate', 'contract_hours', 'status', 'avatar_path', 'address', 'emergency_contact', 'last_login_at',
            ]);
        });

        Schema::dropIfExists('departments');
    }
};
