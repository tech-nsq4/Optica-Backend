<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 10);
            $table->string('national_id', 10)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('preferred_channel', 20)->default('whatsapp');
            $table->boolean('is_business')->default(false);
            $table->string('vat_number', 15)->nullable();
            $table->string('cr_number', 10)->nullable();
            $table->json('address')->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->boolean('health_data_consent')->default(false);
            $table->foreignId('last_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->unsignedBigInteger('total_purchases')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['subscriber_id', 'phone']);
            $table->index(['subscriber_id', 'name']);
            $table->index(['subscriber_id', 'is_business']);
            $table->index(['subscriber_id', 'archived_at']);
            $table->index(['subscriber_id', 'national_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
