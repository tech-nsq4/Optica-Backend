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
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable()->after('phone');
            $table->foreignId('working_branch_id')->nullable()->after('default_branch_id')->constrained('branches')->nullOnDelete();
            $table->date('working_branch_date')->nullable()->after('working_branch_id');

            $table->unique(['subscriber_id', 'username']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['subscriber_id', 'username']);
            $table->dropConstrainedForeignId('working_branch_id');
            $table->dropColumn(['username', 'working_branch_date']);
        });
    }
};
