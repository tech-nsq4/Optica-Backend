<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('network', 20);
            $table->date('settle_date');
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('fee')->default(0);
            $table->unsignedBigInteger('fee_tax')->default(0);
            $table->string('reference', 100)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subscriber_id', 'settle_date']);
            $table->index(['subscriber_id', 'branch_id', 'network']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_settlements');
    }
};
