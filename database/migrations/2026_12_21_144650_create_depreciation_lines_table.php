<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depreciation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('depreciation_run_id')->constrained('depreciation_runs')->cascadeOnDelete();
            $table->foreignId('fixed_asset_id')->constrained('fixed_assets')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->unique(['depreciation_run_id', 'fixed_asset_id']);
            $table->index('fixed_asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depreciation_lines');
    }
};
