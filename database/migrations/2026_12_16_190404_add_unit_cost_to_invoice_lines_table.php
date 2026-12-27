<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('unit_cost')->nullable()->after('unit_price');
            $table->boolean('restocked')->nullable()->after('sort');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost', 'restocked']);
        });
    }
};
