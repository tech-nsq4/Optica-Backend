<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\ProductImport;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImportService
{
    public function __construct(
        private StockService $stockService,
        private CategoryService $categoryService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @return array{headers: list<string>, sample: list<list<string>>}
     */
    public function template(): array
    {
        return [
            'headers' => [
                'sku',
                'name',
                'category_slug',
                'brand_name',
                'barcode',
                'cost',
                'price',
                'vat_category',
                'min_stock',
                'branch_code',
                'qty',
            ],
            'sample' => [
                ['FR-RB5154', 'Clubmaster', 'frame', 'Ray-Ban', '8053672789012', '38000', '69000', 'S', '3', 'B1', '6'],
            ],
            'notes' => [
                'cost and price are integers in halalas (38000 = 380.00 SAR).',
                'category_slug: frame|lens|contact|sunglass|accessory|service',
                'vat_category: S|Z|E',
                'branch_code + qty optional; when both present, opening/receipt stock is applied on confirm.',
                'Upload CSV UTF-8. XLSX can be saved as CSV from Excel.',
            ],
        ];
    }

    public function upload(User $user, UploadedFile $file): ProductImport
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->categoryService->ensureDefaults($subscriber);
        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => ['Unable to read uploaded file.'],
            ]);
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => ['Unable to open uploaded file.'],
            ]);
        }

        $headers = null;
        $parsed = [];
        $rowNumber = 0;

        while (($raw = fgetcsv($handle)) !== false) {
            $rowNumber++;
            if ($rowNumber === 1) {
                $headers = array_map(static fn ($h) => Str::of((string) $h)->lower()->trim()->toString(), $raw);

                continue;
            }

            if ($this->rowEmpty($raw)) {
                continue;
            }

            $assoc = $this->mapRow($headers ?? [], $raw);
            $parsed[] = $this->validateRow($subscriber, $assoc, $rowNumber);

            if (count($parsed) > 2000) {
                fclose($handle);
                throw ValidationException::withMessages([
                    'file' => ['Maximum 2000 data rows allowed.'],
                ]);
            }
        }

        fclose($handle);

        if ($parsed === []) {
            throw ValidationException::withMessages([
                'file' => ['No data rows found in the file.'],
            ]);
        }

        $valid = count(array_filter($parsed, static fn (array $r): bool => $r['errors'] === []));
        $errors = count($parsed) - $valid;

        return ProductImport::query()->create([
            'subscriber_id' => $subscriber->id,
            'uploaded_by' => $user->id,
            'original_filename' => $file->getClientOriginalName(),
            'status' => ProductImport::STATUS_REVIEW,
            'total_rows' => count($parsed),
            'valid_rows' => $valid,
            'error_rows' => $errors,
            'imported_rows' => 0,
            'rows' => $parsed,
        ]);
    }

    public function show(User $user, ProductImport $import): ProductImport
    {
        $this->assertOwns($user, $import);

        return $import;
    }

    public function confirm(User $user, ProductImport $import): ProductImport
    {
        $this->assertOwns($user, $import);
        $subscriber = $this->subscriberOrFail($user);

        if ($import->status !== ProductImport::STATUS_REVIEW) {
            throw ValidationException::withMessages([
                'import' => ['Only imports in review status can be confirmed.'],
            ]);
        }

        if ((int) $import->error_rows > 0) {
            throw ValidationException::withMessages([
                'import' => ['Fix or remove error rows before confirming.'],
            ]);
        }

        return DB::transaction(function () use ($user, $subscriber, $import): ProductImport {
            $imported = 0;

            foreach ((array) $import->rows as $row) {
                $data = $row['data'] ?? [];
                $sku = (string) $data['sku'];

                $category = Category::query()
                    ->where('subscriber_id', $subscriber->id)
                    ->where('slug', $data['category_slug'])
                    ->firstOrFail();

                $brand = null;
                if (filled($data['brand_name'] ?? null)) {
                    $brand = Brand::query()->firstOrCreate(
                        [
                            'subscriber_id' => $subscriber->id,
                            'name' => trim((string) $data['brand_name']),
                        ],
                        ['is_active' => true],
                    );
                }

                $product = Product::query()->updateOrCreate(
                    [
                        'subscriber_id' => $subscriber->id,
                        'sku' => $sku,
                    ],
                    [
                        'name' => (string) $data['name'],
                        'category_id' => $category->id,
                        'brand_id' => $brand?->id,
                        'barcode' => $data['barcode'] ?? null,
                        'cost' => (int) $data['cost'],
                        'price' => (int) $data['price'],
                        'vat_category' => VatCategory::from((string) ($data['vat_category'] ?? 'S')),
                        'min_stock' => (int) ($data['min_stock'] ?? 0),
                        'track_stock' => ! in_array($category->slug, ['service', 'lens'], true),
                        'is_active' => true,
                    ],
                );

                if ($product->track_stock && filled($data['branch_code'] ?? null) && (int) ($data['qty'] ?? 0) > 0) {
                    $branch = Branch::query()
                        ->where('subscriber_id', $subscriber->id)
                        ->where('code', (string) $data['branch_code'])
                        ->firstOrFail();

                    $this->accountingPeriodGuard->assertTodayOpen($subscriber->id);

                    if ((int) $data['cost'] > 0) {
                        $this->stockService->assertCostKnown($product, [(int) $branch->id], 'import');
                    }

                    $this->stockService->move(
                        product: $product,
                        branchId: $branch->id,
                        qtyDelta: (int) $data['qty'],
                        type: StockMovementType::Receipt,
                        userId: $user->id,
                        unitCost: (int) $data['cost'],
                        referenceType: 'product_import',
                        referenceId: $import->id,
                    );
                }

                $imported++;
            }

            $import->forceFill([
                'status' => ProductImport::STATUS_CONFIRMED,
                'imported_rows' => $imported,
                'confirmed_at' => now(),
            ])->save();

            $this->journalPostingService->postProductImport((int) $subscriber->id, (int) $import->id, $user->id);

            return $import->fresh() ?? $import;
        });
    }

    /**
     * @param  list<string>  $headers
     * @param  list<null|string>  $raw
     * @return array<string, mixed>
     */
    private function mapRow(array $headers, array $raw): array
    {
        $assoc = [];
        foreach ($headers as $i => $key) {
            if ($key === '') {
                continue;
            }
            $assoc[$key] = isset($raw[$i]) ? trim((string) $raw[$i]) : null;
        }

        return $assoc;
    }

    /**
     * @param  array<string, mixed>  $assoc
     * @return array{row: int, data: array<string, mixed>, errors: list<string>}
     */
    private function validateRow(Subscriber $subscriber, array $assoc, int $rowNumber): array
    {
        $errors = [];
        $sku = (string) ($assoc['sku'] ?? '');
        $name = (string) ($assoc['name'] ?? '');
        $categorySlug = (string) ($assoc['category_slug'] ?? '');

        if ($sku === '') {
            $errors[] = 'sku is required';
        }
        if ($name === '') {
            $errors[] = 'name is required';
        }
        if ($categorySlug === '') {
            $errors[] = 'category_slug is required';
        } elseif (! Category::query()->where('subscriber_id', $subscriber->id)->where('slug', $categorySlug)->exists()) {
            $errors[] = "unknown category_slug: {$categorySlug}";
        }

        $cost = $assoc['cost'] ?? null;
        $price = $assoc['price'] ?? null;
        if ($cost === null || $cost === '' || ! ctype_digit((string) $cost)) {
            $errors[] = 'cost must be an integer in halalas';
        }
        if ($price === null || $price === '' || ! ctype_digit((string) $price)) {
            $errors[] = 'price must be an integer in halalas';
        }

        $vat = strtoupper((string) ($assoc['vat_category'] ?? 'S'));
        if (! in_array($vat, ['S', 'Z', 'E'], true)) {
            $errors[] = 'vat_category must be S, Z, or E';
        }

        $branchCode = $assoc['branch_code'] ?? null;
        $qty = $assoc['qty'] ?? null;
        if (filled($branchCode) || filled($qty)) {
            if (! filled($branchCode) || ! filled($qty)) {
                $errors[] = 'branch_code and qty must be provided together';
            } else {
                if (! Branch::query()->where('subscriber_id', $subscriber->id)->where('code', (string) $branchCode)->exists()) {
                    $errors[] = "unknown branch_code: {$branchCode}";
                }
                if (! ctype_digit((string) $qty) || (int) $qty < 1) {
                    $errors[] = 'qty must be a positive integer';
                }
            }
        }

        return [
            'row' => $rowNumber,
            'data' => [
                'sku' => $sku,
                'name' => $name,
                'category_slug' => $categorySlug,
                'brand_name' => $assoc['brand_name'] ?? null,
                'barcode' => $assoc['barcode'] ?? null,
                'cost' => ctype_digit((string) $cost) ? (int) $cost : null,
                'price' => ctype_digit((string) $price) ? (int) $price : null,
                'vat_category' => $vat,
                'min_stock' => ctype_digit((string) ($assoc['min_stock'] ?? '0')) ? (int) $assoc['min_stock'] : 0,
                'branch_code' => filled($branchCode) ? (string) $branchCode : null,
                'qty' => ctype_digit((string) $qty) ? (int) $qty : null,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<null|string>  $raw
     */
    private function rowEmpty(array $raw): bool
    {
        foreach ($raw as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function assertOwns(User $user, ProductImport $import): void
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $import->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
