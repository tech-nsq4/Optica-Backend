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
        Schema::table('branches', function (Blueprint $table): void {
            $table->string('building_no', 20)->nullable()->after('phone');
            $table->string('street')->nullable()->after('building_no');
            $table->string('district')->nullable()->after('street');
            $table->string('postal_code', 10)->nullable()->after('city');
            $table->string('additional_no', 20)->nullable()->after('postal_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn([
                'building_no',
                'street',
                'district',
                'postal_code',
                'additional_no',
            ]);
        });
    }
};
