<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('entry_date');
            $table->string('kind', 20);
            $table->string('account', 20);
            $table->string('target_account', 20)->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('description')->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subscriber_id', 'entry_date']);
            $table->index(['subscriber_id', 'branch_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_entries');
    }
};
