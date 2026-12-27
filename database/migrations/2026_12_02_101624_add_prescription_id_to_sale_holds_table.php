<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_holds', function (Blueprint $table): void {
            $table->foreignId('prescription_id')
                ->nullable()
                ->after('cashier_id')
                ->constrained('prescriptions')
                ->nullOnDelete();

            $table->index(['subscriber_id', 'prescription_id']);
        });
    }

    public function down(): void
    {
        Schema::table('sale_holds', function (Blueprint $table): void {
            $table->dropIndex(['subscriber_id', 'prescription_id']);
            $table->dropConstrainedForeignId('prescription_id');
        });
    }
};
