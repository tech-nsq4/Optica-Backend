<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('cancel_requested_at')->nullable()->after('trial_ends_at');
            $table->timestamp('cancels_at')->nullable()->after('cancel_requested_at');
            $table->string('cancel_reason')->nullable()->after('cancels_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['cancel_requested_at', 'cancels_at', 'cancel_reason']);
        });
    }
};
