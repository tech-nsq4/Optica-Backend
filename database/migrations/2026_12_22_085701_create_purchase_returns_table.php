<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->constrained('purchase_invoices')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('number');
            $table->date('return_date');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('stock_cost')->default(0);
            $table->unsignedBigInteger('refund_amount')->default(0);
            $table->string('refund_method', 30)->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->unsignedInteger('pieces_count')->default(0);
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subscriber_id', 'number']);
            $table->index(['subscriber_id', 'return_date']);
            $table->index(['purchase_invoice_id']);
        });

        Schema::create('purchase_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $table->foreignId('purchase_line_id')->constrained('purchase_lines')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('net');
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('avg_cost')->default(0);
            $table->timestamps();

            $table->index(['purchase_line_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_lines');
        Schema::dropIfExists('purchase_returns');
    }
};
