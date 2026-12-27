<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('original_invoice_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('invoices')
                ->nullOnDelete();
            $table->string('return_reason', 40)->nullable()->after('payment_status');
            $table->string('return_note', 500)->nullable()->after('return_reason');

            $table->index(['subscriber_id', 'original_invoice_id']);
        });

        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->foreignId('original_invoice_line_id')
                ->nullable()
                ->after('product_id')
                ->constrained('invoice_lines')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('original_invoice_line_id');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['subscriber_id', 'original_invoice_id']);
            $table->dropConstrainedForeignId('original_invoice_id');
            $table->dropColumn(['return_reason', 'return_note']);
        });
    }
};
