<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<array{slug: string, name: string, name_ar: string, requires_brand: bool, track_stock_default: bool, sort: int}>
     */
    private array $defaults = [
        ['slug' => 'frame', 'name' => 'Frame', 'name_ar' => 'إطار', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 1],
        ['slug' => 'lens', 'name' => 'Lens', 'name_ar' => 'عدسة طبية', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 2],
        ['slug' => 'contact', 'name' => 'Contact lens', 'name_ar' => 'عدسة لاصقة', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 3],
        ['slug' => 'sunglass', 'name' => 'Sunglass', 'name_ar' => 'نظارة شمسية', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 4],
        ['slug' => 'accessory', 'name' => 'Accessory', 'name_ar' => 'إكسسوار', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 5],
        ['slug' => 'service', 'name' => 'Service', 'name_ar' => 'خدمة', 'requires_brand' => false, 'track_stock_default' => false, 'sort' => 6],
    ];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('category_id')
                ->nullable()
                ->after('barcode')
                ->constrained('product_categories')
                ->restrictOnDelete();
        });

        if (Schema::hasColumn('products', 'category')) {
            $subscriberIds = DB::table('products')->distinct()->pluck('subscriber_id');

            foreach ($subscriberIds as $subscriberId) {
                $map = $this->ensureDefaults((int) $subscriberId);

                $products = DB::table('products')
                    ->where('subscriber_id', $subscriberId)
                    ->get(['id', 'category']);

                foreach ($products as $product) {
                    $slug = (string) $product->category;
                    $categoryId = $map[$slug] ?? $map['accessory'];

                    DB::table('products')
                        ->where('id', $product->id)
                        ->update(['category_id' => $categoryId]);
                }
            }

            Schema::table('products', function (Blueprint $table): void {
                $table->dropIndex(['subscriber_id', 'category']);
                $table->dropColumn('category');
            });
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->index(['subscriber_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('category', 30)->nullable()->after('barcode');
        });

        $products = DB::table('products')
            ->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->get(['products.id', 'product_categories.slug']);

        foreach ($products as $product) {
            DB::table('products')
                ->where('id', $product->id)
                ->update(['category' => $product->slug ?? 'accessory']);
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('category_id');
            $table->string('category', 30)->nullable(false)->change();
            $table->index(['subscriber_id', 'category']);
        });
    }

    /**
     * @return array<string, int>
     */
    private function ensureDefaults(int $subscriberId): array
    {
        $map = [];

        foreach ($this->defaults as $row) {
            $existing = DB::table('product_categories')
                ->where('subscriber_id', $subscriberId)
                ->where('slug', $row['slug'])
                ->first();

            if ($existing !== null) {
                $map[$row['slug']] = (int) $existing->id;

                continue;
            }

            $id = DB::table('product_categories')->insertGetId([
                'subscriber_id' => $subscriberId,
                'name' => $row['name'],
                'name_ar' => $row['name_ar'],
                'slug' => $row['slug'],
                'requires_brand' => $row['requires_brand'],
                'track_stock_default' => $row['track_stock_default'],
                'sort' => $row['sort'],
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $map[$row['slug']] = $id;
        }

        return $map;
    }
};
