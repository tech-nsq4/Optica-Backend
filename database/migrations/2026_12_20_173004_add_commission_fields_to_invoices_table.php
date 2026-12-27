<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('salesperson_id')->nullable()->after('cashier_id')->constrained('users')->nullOnDelete();
            $table->decimal('commission_rate', 5, 2)->nullable()->after('salesperson_id');
            $table->unsignedBigInteger('commission_amount')->default(0)->after('commission_rate');

            $table->index(['subscriber_id', 'salesperson_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['subscriber_id', 'salesperson_id', 'issued_at']);
            $table->dropConstrainedForeignId('salesperson_id');
            $table->dropColumn(['commission_rate', 'commission_amount']);
        });
    }
};
