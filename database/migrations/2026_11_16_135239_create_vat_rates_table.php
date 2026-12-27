<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('rate', 5, 2);
            $table->date('effective_from');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique('effective_from');
            $table->index(['effective_from', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_rates');
    }
};
