<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Product;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a supplier's CSV/XLSX sheet into purchase lines the purchase form can prefill; nothing is saved.
 */
class PurchaseLineImportService
{
    public const MAX_ROWS = 500;

    /**
     * Accepted header spellings per field, compared after lower-casing and replacing spaces/dashes with underscores.
     *
     * @var array<string, list<string>>
     */
    private const HEADER_ALIASES = [
        'sku' => ['sku', 'code', 'item_code', 'product_code', 'الكود', 'كود', 'كود_الصنف', 'رقم_الصنف'],
        'barcode' => ['barcode', 'ean', 'upc', 'الباركود', 'باركود'],
        'name' => ['name', 'description', 'item', 'product', 'الصنف', 'اسم_الصنف', 'الوصف'],
        'qty' => ['qty', 'quantity', 'الكمية', 'كمية', 'العدد'],
        'unit_cost_sar' => ['unit_cost_sar', 'unit_price', 'price', 'cost', 'السعر', 'سعر_الوحدة', 'التكلفة', 'سعر'],
        'unit_cost' => ['unit_cost', 'unit_cost_halalas'],
    ];

    public function __construct(private SpreadsheetReader $spreadsheetReader) {}

    /**
     * @return array{headers: list<string>, sample: list<list<string>>, notes: list<string>}
     */
    public function template(): array
    {
        return [
            'headers' => ['sku', 'barcode', 'name', 'qty', 'unit_cost_sar'],
            'sample' => [
                ['FR-RB5154', '8053672789012', 'Ray-Ban Clubmaster', '6', '380.00'],
                ['', '8053672000017', 'Ray-Ban Aviator', '2', '415.50'],
            ],
            'notes' => [
                'Each row needs sku or barcode (sku is matched first), qty and unit_cost_sar.',
                'unit_cost_sar is in SAR with up to 2 decimals; use a unit_cost column instead for halalas.',
                'Prices follow the price_mode chosen on the purchase form (exclusive or inclusive of VAT).',
                'Upload CSV (UTF-8) or XLSX; only the first sheet is read. Arabic headers like الكود / الكمية / السعر also work.',
            ],
        ];
    }

    /**
     * @return array{
     *     file_name: string,
     *     rows: list<array{row: int, sku: string|null, barcode: string|null, name: string|null, qty: int|null, unit_cost: int|null, product: array{id: int, sku: string, name: string}|null, errors: list<string>}>,
     *     lines: list<array{product_id: int, qty: int, unit_cost: int}>,
     *     summary: array{total_rows: int, valid_rows: int, error_rows: int, total_qty: int, subtotal: int}
     * }
     */
    public function parse(User $user, UploadedFile $file): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $sheetRows = $this->spreadsheetReader->rows($file, self::MAX_ROWS + 1);

        if ($sheetRows === []) {
            throw ValidationException::withMessages(['file' => ['The file is empty.']]);
        }

        $columns = $this->mapHeaders(array_shift($sheetRows)['cells']);

        if ($sheetRows === []) {
            throw ValidationException::withMessages(['file' => ['No data rows found in the file.']]);
        }

        $cell = fn (array $cells, string $field): ?string => isset($columns[$field]) && ($cells[$columns[$field]] ?? '') !== ''
            ? (string) $cells[$columns[$field]]
            : null;

        $products = $this->productsFor(
            $subscriber,
            array_filter(array_map(fn (array $row): ?string => $cell($row['cells'], 'sku'), $sheetRows)),
            array_filter(array_map(fn (array $row): ?string => $cell($row['cells'], 'barcode'), $sheetRows)),
        );

        $rows = [];
        $lines = [];

        foreach ($sheetRows as $sheetRow) {
            $sku = $cell($sheetRow['cells'], 'sku');
            $barcode = $cell($sheetRow['cells'], 'barcode');
            $errors = [];

            $product = ($sku !== null ? $products['sku'][Str::lower($sku)] ?? null : null)
                ?? ($barcode !== null ? $products['barcode'][$barcode] ?? null : null);

            if ($sku === null && $barcode === null) {
                $errors[] = 'sku or barcode is required';
            } elseif ($product === null) {
                $errors[] = 'product not found: '.($sku ?? $barcode);
            } elseif (! $product->track_stock) {
                $errors[] = 'product '.$product->sku.' does not track stock';
            }

            $qty = $this->wholeNumber($cell($sheetRow['cells'], 'qty'));
            if ($qty === null || $qty < 1) {
                $errors[] = 'qty must be a whole number of at least 1';
            }

            $unitCost = isset($columns['unit_cost'])
                ? $this->wholeNumber($cell($sheetRow['cells'], 'unit_cost'))
                : $this->sarToHalalas($cell($sheetRow['cells'], 'unit_cost_sar'));
            if ($unitCost === null) {
                $errors[] = isset($columns['unit_cost'])
                    ? 'unit_cost must be a whole number of halalas'
                    : 'unit_cost_sar must be an amount in SAR with up to 2 decimals';
            }

            $rows[] = [
                'row' => $sheetRow['row'],
                'sku' => $sku,
                'barcode' => $barcode,
                'name' => $cell($sheetRow['cells'], 'name'),
                'qty' => $qty,
                'unit_cost' => $unitCost,
                'product' => $product === null ? null : ['id' => (int) $product->id, 'sku' => (string) $product->sku, 'name' => (string) $product->name],
                'errors' => $errors,
            ];

            if ($errors === [] && $product !== null && $qty !== null && $unitCost !== null) {
                $lines[] = ['product_id' => (int) $product->id, 'qty' => $qty, 'unit_cost' => $unitCost];
            }
        }

        return [
            'file_name' => $file->getClientOriginalName(),
            'rows' => $rows,
            'lines' => $lines,
            'summary' => [
                'total_rows' => count($rows),
                'valid_rows' => count($lines),
                'error_rows' => count($rows) - count($lines),
                'total_qty' => array_sum(array_column($lines, 'qty')),
                'subtotal' => array_sum(array_map(fn (array $line): int => $line['qty'] * $line['unit_cost'], $lines)),
            ],
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function mapHeaders(array $headers): array
    {
        $columns = [];

        foreach ($headers as $index => $header) {
            $key = Str::of($header)->lower()->trim()->replaceMatches('/[\s\-]+/u', '_')->toString();

            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (! isset($columns[$field]) && in_array($key, $aliases, true)) {
                    $columns[$field] = $index;
                }
            }
        }

        if ((! isset($columns['sku']) && ! isset($columns['barcode'])) || ! isset($columns['qty']) || (! isset($columns['unit_cost_sar']) && ! isset($columns['unit_cost']))) {
            throw ValidationException::withMessages([
                'file' => ['The first row must name the columns: sku or barcode, qty, and unit_cost_sar (or unit_cost in halalas).'],
            ]);
        }

        return $columns;
    }

    /**
     * @param  array<int, string>  $skus
     * @param  array<int, string>  $barcodes
     * @return array{sku: array<string, Product>, barcode: array<string, Product>}
     */
    private function productsFor(Subscriber $subscriber, array $skus, array $barcodes): array
    {
        $products = Product::query()
            ->where('subscriber_id', $subscriber->id)
            ->where(function ($query) use ($skus, $barcodes): void {
                $query->whereIn('sku', array_values(array_unique($skus)))
                    ->orWhereIn('barcode', array_values(array_unique($barcodes)));
            })
            ->get(['id', 'sku', 'barcode', 'name', 'track_stock']);

        return [
            'sku' => $products->keyBy(fn (Product $product): string => Str::lower((string) $product->sku))->all(),
            'barcode' => $products->filter(fn (Product $product): bool => filled($product->barcode))->keyBy('barcode')->all(),
        ];
    }

    private function wholeNumber(?string $value): ?int
    {
        $value = $this->latinDigits($value);

        if ($value === null || preg_match('/^\d+(\.0+)?$/', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }

    private function sarToHalalas(?string $value): ?int
    {
        $value = $this->latinDigits($value);

        if ($value !== null) {
            $value = str_replace(',', '', $value);
        }

        if ($value === null || preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '0', 2, '0');
    }

    /**
     * Excel sheets from Arabic locales may carry Arabic-Indic digits and the Arabic decimal separator.
     */
    private function latinDigits(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = strtr(trim($value), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => ',', ' ' => '',
        ]);

        return $value === '' ? null : $value;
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
