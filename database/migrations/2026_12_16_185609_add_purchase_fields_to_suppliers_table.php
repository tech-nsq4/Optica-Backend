<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('vat_number', 20)->nullable()->after('email');
            $table->unsignedSmallInteger('payment_terms_days')->default(30)->after('vat_number');
            $table->string('notes')->nullable()->after('payment_terms_days');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropColumn(['vat_number', 'payment_terms_days', 'notes']);
        });
    }
};
