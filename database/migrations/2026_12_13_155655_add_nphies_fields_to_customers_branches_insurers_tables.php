<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('identity_type', 20)->nullable()->after('national_id');
            $table->string('nationality', 2)->nullable()->after('identity_type');
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->string('provider_id', 40)->nullable()->after('code');
        });

        Schema::table('insurers', function (Blueprint $table): void {
            $table->string('payer_license', 40)->nullable()->after('nphies_payer_id');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['identity_type', 'nationality']);
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn('provider_id');
        });

        Schema::table('insurers', function (Blueprint $table): void {
            $table->dropColumn('payer_license');
        });
    }
};
