<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('sku', 40)->nullable();
            $table->string('name');
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('taxable');
            $table->string('vat_category', 5)->default('S');
            $table->unsignedInteger('vat_rate')->default(15);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['invoice_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
    }
};
