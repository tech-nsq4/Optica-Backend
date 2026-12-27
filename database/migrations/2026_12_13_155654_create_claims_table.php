<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('prescription_id')->nullable()->constrained('prescriptions')->nullOnDelete();
            $table->foreignId('preauth_id')->nullable()->constrained('claims')->nullOnDelete();
            $table->string('number', 40);
            $table->string('type', 30);
            $table->string('status', 30);
            $table->string('source', 20)->default('draft');
            $table->unsignedBigInteger('amount')->default(0);
            $table->unsignedBigInteger('approved_amount')->nullable();
            $table->string('gateway_ref', 120)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->json('response')->nullable();
            $table->json('eligibility_snapshot')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subscriber_id', 'number']);
            $table->index(['subscriber_id', 'status']);
            $table->index(['subscriber_id', 'insurer_id']);
            $table->index(['subscriber_id', 'type']);
            $table->index(['subscriber_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
    }
};
