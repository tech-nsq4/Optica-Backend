<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('number', 40);
            $table->string('type', 20)->default('sale');
            $table->string('subtype', 20)->default('simplified');
            $table->uuid('idempotency_key');
            $table->unsignedBigInteger('gross')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('taxable')->default(0);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('insurance_share')->default(0);
            $table->unsignedBigInteger('paid')->default(0);
            $table->string('payment_status', 20)->default('unpaid');
            $table->json('seller_snapshot')->nullable();
            $table->json('buyer_snapshot')->nullable();
            $table->string('zatca_status', 30)->default('pending');
            $table->timestamp('issued_at');
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subscriber_id', 'idempotency_key']);
            $table->unique(['subscriber_id', 'branch_id', 'number']);
            $table->index(['subscriber_id', 'issued_at']);
            $table->index(['subscriber_id', 'customer_id']);
            $table->index(['branch_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
