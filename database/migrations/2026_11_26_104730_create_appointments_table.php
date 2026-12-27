<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('examiner_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 30);
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('duration_min');
            $table->string('status', 20)->default('booked');
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->boolean('send_reminder')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['subscriber_id', 'branch_id', 'starts_at']);
            $table->index(['examiner_id', 'starts_at']);
            $table->index(['subscriber_id', 'status', 'starts_at']);
            $table->index(['customer_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
