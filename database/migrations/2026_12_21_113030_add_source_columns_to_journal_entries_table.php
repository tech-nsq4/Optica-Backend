<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->string('source_type', 40)->nullable()->after('notes');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->foreignId('reverses_entry_id')->nullable()->after('source_id')->constrained('journal_entries')->nullOnDelete();

            $table->index(['subscriber_id', 'source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex(['subscriber_id', 'source_type', 'source_id']);
            $table->dropConstrainedForeignId('reverses_entry_id');
            $table->dropColumn(['source_type', 'source_id']);
        });
    }
};
