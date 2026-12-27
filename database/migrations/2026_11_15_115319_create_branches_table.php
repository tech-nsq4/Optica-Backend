<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('city')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('zatca_status', 30)->default('not_linked');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['subscriber_id', 'code']);
            $table->index('subscriber_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
