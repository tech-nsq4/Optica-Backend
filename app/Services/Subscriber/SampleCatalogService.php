<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\User;

class SampleCatalogService
{
    public function __construct(
        private CategoryService $categoryService,
        private ProductService $productService,
    ) {}

    public function seed(User $owner, Branch $branch): void
    {
        $subscriber = $owner->subscriber;

        if ($subscriber === null) {
            return;
        }

        $this->categoryService->ensureDefaults($subscriber);

        $frameId = (int) Category::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('slug', 'frame')
            ->value('id');
        $lensId = (int) Category::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('slug', 'lens')
            ->value('id');
        $serviceId = (int) Category::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('slug', 'service')
            ->value('id');

        $this->productService->create($owner, [
            'category_id' => $frameId,
            'name' => 'إطار كلاسيك',
            'brand_name' => 'Optic Sample',
            'sku' => 'FR-SAMPLE-1',
            'price' => 20000,
            'cost' => 8000,
            'min_stock' => 1,
            'opening_stock' => [
                ['branch_id' => $branch->id, 'qty' => 4],
            ],
        ]);

        $this->productService->create($owner, [
            'category_id' => $lensId,
            'name' => 'عدسة طبية',
            'brand_name' => 'Optic Sample',
            'sku' => 'LN-SAMPLE-1',
            'price' => 15000,
            'cost' => 5000,
            'min_stock' => 1,
            'made_to_order' => true,
            'opening_stock' => [
                ['branch_id' => $branch->id, 'qty' => 8],
            ],
        ]);

        $this->productService->create($owner, [
            'category_id' => $serviceId,
            'name' => 'فحص نظر',
            'sku' => 'SV-EXAM',
            'price' => 10000,
        ]);
    }
}
