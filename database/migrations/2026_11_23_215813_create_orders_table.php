<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('lab_id')->nullable()->constrained('labs')->nullOnDelete();
            $table->string('number', 40);
            $table->string('lab_ref', 80)->nullable();
            $table->json('prescription_snapshot')->nullable();
            $table->string('seg_height', 40)->nullable();
            $table->text('lab_note')->nullable();
            $table->string('stage', 20);
            $table->date('due_at')->nullable();
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('deposit')->default(0);
            $table->unsignedBigInteger('insurance_share')->default(0);
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subscriber_id', 'number']);
            $table->index(['subscriber_id', 'stage', 'due_at']);
            $table->index(['subscriber_id', 'lab_id']);
            $table->index(['subscriber_id', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
