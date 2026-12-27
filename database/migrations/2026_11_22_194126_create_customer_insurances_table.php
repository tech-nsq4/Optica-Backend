<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_insurances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('insurer_id')->constrained('insurers')->restrictOnDelete();
            $table->string('policy_no', 40);
            $table->string('member_no', 40)->nullable();
            $table->string('class', 40)->nullable();
            $table->unsignedInteger('optical_cap')->nullable();
            $table->date('starts_at')->nullable();
            $table->date('expires_at');
            $table->timestamps();

            $table->index(['customer_id', 'expires_at']);
            $table->index(['insurer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_insurances');
    }
};
