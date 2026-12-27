<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('slug')->unique();
            $table->string('vat_number', 20)->nullable();
            $table->string('cr_number', 20)->nullable();
            $table->string('city')->nullable();
            $table->string('owner_name');
            $table->string('owner_phone', 20);
            $table->string('owner_email')->nullable();
            $table->string('status', 30);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspend_reason')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('owner_phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscribers');
    }
};
