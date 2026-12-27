<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table) {
            $table->string('activity')->nullable()->after('cr_number');
            $table->string('moh_license', 50)->nullable()->after('activity');
            $table->string('brand_color', 7)->nullable()->after('moh_license');
            $table->string('logo_path')->nullable()->after('brand_color');
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', function (Blueprint $table) {
            $table->dropColumn(['activity', 'moh_license', 'brand_color', 'logo_path']);
        });
    }
};
