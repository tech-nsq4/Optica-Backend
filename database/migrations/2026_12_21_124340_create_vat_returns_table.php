<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->bigInteger('output_vat')->default(0);
            $table->bigInteger('input_vat')->default(0);
            $table->bigInteger('net_vat')->default(0);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->date('paid_at')->nullable();
            $table->string('payment_account', 10)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['subscriber_id', 'period_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_returns');
    }
};
