<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vat_return_id')->constrained('vat_returns')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->bigInteger('output_vat')->default(0);
            $table->bigInteger('input_vat')->default(0);
            $table->bigInteger('net_vat')->default(0);
            $table->timestamps();

            $table->unique(['vat_return_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_return_lines');
    }
};
