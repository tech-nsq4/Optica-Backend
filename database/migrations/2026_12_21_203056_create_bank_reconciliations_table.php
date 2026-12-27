<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('month', 7);
            $table->date('period_from');
            $table->date('period_to');
            $table->bigInteger('statement_opening')->default(0);
            $table->bigInteger('statement_closing')->default(0);
            $table->string('original_filename')->nullable();
            $table->string('status', 10)->default('open');
            $table->bigInteger('book_balance')->nullable();
            $table->unsignedBigInteger('outstanding_deposits')->nullable();
            $table->unsignedBigInteger('outstanding_withdrawals')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subscriber_id', 'account_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliations');
    }
};
