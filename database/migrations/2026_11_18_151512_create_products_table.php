<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->string('sku', 40);
            $table->string('barcode', 32)->nullable();
            $table->string('category', 30);
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('name', 150);
            $table->json('attributes')->nullable();
            $table->unsignedInteger('cost')->nullable();
            $table->unsignedInteger('price');
            $table->string('vat_category', 1)->default('S');
            $table->boolean('track_stock')->default(true);
            $table->boolean('made_to_order')->default(false);
            $table->unsignedInteger('min_stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['subscriber_id', 'sku']);
            $table->unique(['subscriber_id', 'barcode']);
            $table->index(['subscriber_id', 'category']);
            $table->index(['subscriber_id', 'brand_id']);
            $table->index(['subscriber_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
