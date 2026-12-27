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
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('subscriber_id')
                ->after('id')
                ->constrained('subscribers')
                ->cascadeOnDelete();
            $table->string('phone', 20)->after('name');
            $table->string('email')->nullable()->change();
            $table->unsignedBigInteger('role_id')->nullable()->after('password');
            $table->boolean('all_branches')->default(false)->after('role_id');
            $table->foreignId('default_branch_id')
                ->nullable()
                ->after('all_branches')
                ->constrained('branches')
                ->nullOnDelete();
            $table->string('title')->nullable()->after('default_branch_id');
            $table->string('employee_no')->nullable()->after('title');
            $table->boolean('must_change_password')->default(false)->after('employee_no');
            $table->boolean('is_active')->default(true)->after('must_change_password');
            $table->json('login_hours')->nullable()->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('login_hours');

            $table->unique(['subscriber_id', 'phone']);
            $table->index('phone');
            $table->index(['subscriber_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['subscriber_id', 'phone']);
            $table->dropIndex(['phone']);
            $table->dropIndex(['subscriber_id', 'is_active']);
            $table->dropConstrainedForeignId('default_branch_id');
            $table->dropConstrainedForeignId('subscriber_id');
            $table->dropColumn([
                'phone',
                'role_id',
                'all_branches',
                'title',
                'employee_no',
                'must_change_password',
                'is_active',
                'login_hours',
                'last_login_at',
            ]);
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('email');
        });
    }
};
