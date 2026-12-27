<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->unsignedTinyInteger('max_discount_pct')->default(0);
            $table->unsignedBigInteger('max_return_amount')->default(0);
            $table->unsignedInteger('invoice_days')->default(0);
            $table->timestamps();

            $table->unique('role_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_limits');
    }
};
