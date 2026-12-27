<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_health_incidents', function (Blueprint $table) {
            $table->id();
            $table->date('occurred_on');
            $table->string('severity', 30);
            $table->string('title');
            $table->text('detail')->nullable();
            $table->timestamps();

            $table->index(['occurred_on', 'id']);
            $table->index('severity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_health_incidents');
    }
};
