<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('category', 60)->nullable();
            $table->string('acquisition_type', 20);
            $table->date('acquired_at');
            $table->unsignedBigInteger('cost');
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('salvage_value')->default(0);
            $table->unsignedInteger('useful_life_months');
            $table->unsignedBigInteger('opening_depreciation')->default(0);
            $table->string('payment_account', 10)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('disposed_at')->nullable();
            $table->unsignedBigInteger('disposal_proceeds')->default(0);
            $table->unsignedBigInteger('disposal_vat')->default(0);
            $table->string('disposal_account', 10)->nullable();
            $table->string('disposal_reason', 500)->nullable();
            $table->foreignId('disposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subscriber_id', 'branch_id']);
            $table->index(['subscriber_id', 'acquired_at']);
            $table->index(['subscriber_id', 'disposed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
    }
};
