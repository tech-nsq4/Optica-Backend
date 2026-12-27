<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->json('payload');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['subscriber_id', 'branch_id', 'cashier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_holds');
    }
};
