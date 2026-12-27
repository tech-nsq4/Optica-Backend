<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('lens_type_id')->nullable()->after('seg_height')->constrained('lens_options')->nullOnDelete();
            $table->string('lens_type', 80)->nullable()->after('lens_type_id');
            $table->json('coatings')->nullable()->after('lens_type');
            $table->string('tint', 60)->nullable()->after('coatings');
            $table->decimal('pd_right', 4, 1)->nullable()->after('tint');
            $table->decimal('pd_left', 4, 1)->nullable()->after('pd_right');
            $table->decimal('seg_height_right', 4, 1)->nullable()->after('pd_left');
            $table->decimal('seg_height_left', 4, 1)->nullable()->after('seg_height_right');
            $table->string('frame_source', 20)->nullable()->after('seg_height_left');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lens_type_id');
            $table->dropColumn([
                'lens_type',
                'coatings',
                'tint',
                'pd_right',
                'pd_left',
                'seg_height_right',
                'seg_height_left',
                'frame_source',
            ]);
        });
    }
};
