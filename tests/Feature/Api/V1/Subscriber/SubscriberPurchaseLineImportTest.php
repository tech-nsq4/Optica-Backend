<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, owner: User, frame: Product, aviator: Product, service: Product, supplier: Supplier}
 */
function purchaseLineImportContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $frameCategory = (int) $subscriber->categories()->where('slug', 'frame')->value('id');
    $frame = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => $frameCategory, 'sku' => 'FR-RB5154', 'barcode' => '8053672789012', 'name' => 'Clubmaster', 'track_stock' => true,
    ]);
    $aviator = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => $frameCategory, 'sku' => 'FR-RB3025', 'barcode' => '8053672000017', 'name' => 'Aviator', 'track_stock' => true,
    ]);
    $service = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'service')->value('id'), 'sku' => 'SV-FIT', 'barcode' => null, 'track_stock' => false,
    ]);
    $supplier = Supplier::factory()->create(['subscriber_id' => $subscriber->id]);

    Sanctum::actingAs($owner, ['subscriber']);

    return compact('subscriber', 'branch', 'owner', 'frame', 'aviator', 'service', 'supplier');
}

/**
 * Builds a minimal XLSX (first sheet only) the way Excel stores it: shared strings plus numeric cells.
 *
 * @param  list<list<string|int|float>>  $rows
 */
function purchaseLinesXlsx(array $rows): UploadedFile
{
    $shared = [];
    $sheetRows = '';

    foreach ($rows as $rowIndex => $cells) {
        $rowNumber = $rowIndex + 1;
        $sheetRows .= '<row r="'.$rowNumber.'">';
        foreach ($cells as $columnIndex => $value) {
            $reference = chr(65 + $columnIndex).$rowNumber;
            if (is_string($value)) {
                $shared[] = htmlspecialchars($value, ENT_XML1);
                $sheetRows .= '<c r="'.$reference.'" t="s"><v>'.(count($shared) - 1).'</v></c>';
            } else {
                $sheetRows .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';
            }
        }
        $sheetRows .= '</row>';
    }

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="فاتورة" sheetId="1" r:id="rId7"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/invoice.xml"/></Relationships>');
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.implode('', array_map(fn (string $text): string => '<si><t>'.$text.'</t></si>', $shared)).'</sst>');
    $zip->addFromString('xl/worksheets/invoice.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheetRows.'</sheetData></worksheet>');
    $zip->close();

    $file = UploadedFile::fake()->createWithContent('supplier-invoice.xlsx', (string) file_get_contents($path));
    unlink($path);

    return $file;
}

it('reads a supplier csv into purchase lines, flags bad rows and the lines create a purchase', function () {
    $ctx = purchaseLineImportContext();

    $csv = "\xEF\xBB\xBF".implode("\n", [
        'SKU,Barcode,Name,Qty,Unit Cost SAR',
        'fr-rb5154,,Clubmaster,6,380',
        ',8053672000017,Aviator,2,"1,415.5"',
        'NOPE-1,,Unknown,1,10',
        'SV-FIT,,Fitting,1,50',
        'FR-RB5154,,Clubmaster,0,12.345',
        ',,,,',
    ]);

    $response = $this->post('/api/v1/subscriber/purchases/lines/parse', [
        'file' => UploadedFile::fake()->createWithContent('lines.csv', $csv),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.summary', ['total_rows' => 5, 'valid_rows' => 2, 'error_rows' => 3, 'total_qty' => 8, 'subtotal' => 511100])
        ->assertJsonPath('data.lines', [
            ['product_id' => $ctx['frame']->id, 'qty' => 6, 'unit_cost' => 38000],
            ['product_id' => $ctx['aviator']->id, 'qty' => 2, 'unit_cost' => 141550],
        ])
        ->assertJsonPath('data.rows.0.row', 2)
        ->assertJsonPath('data.rows.0.product.sku', 'FR-RB5154')
        ->assertJsonPath('data.rows.2.errors', ['product not found: NOPE-1'])
        ->assertJsonPath('data.rows.3.errors', ['product SV-FIT does not track stock'])
        ->assertJsonPath('data.rows.4.errors', [
            'qty must be a whole number of at least 1',
            'unit_cost_sar must be an amount in SAR with up to 2 decimals',
        ]);

    $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'draft',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'invoice_date' => now()->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => $response->json('data.lines'),
    ])
        ->assertCreated()
        ->assertJsonPath('data.purchase.subtotal', 511100)
        ->assertJsonPath('data.purchase.pieces_count', 8);
});

it('reads the first sheet of an excel file with arabic headers and digits', function () {
    $ctx = purchaseLineImportContext();

    $file = purchaseLinesXlsx([
        ['الكود', 'الصنف', 'الكمية', 'السعر'],
        ['FR-RB5154', 'كلوب ماستر', 3, 380.5],
        ['FR-RB3025', 'أفياتور', '٤', '٢١٠٫٧٥'],
    ]);

    $this->post('/api/v1/subscriber/purchases/lines/parse', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'supplier-invoice.xlsx')
        ->assertJsonPath('data.rows.0.name', 'كلوب ماستر')
        ->assertJsonPath('data.lines', [
            ['product_id' => $ctx['frame']->id, 'qty' => 3, 'unit_cost' => 38050],
            ['product_id' => $ctx['aviator']->id, 'qty' => 4, 'unit_cost' => 21075],
        ])
        ->assertJsonPath('data.summary.error_rows', 0);

    $this->post('/api/v1/subscriber/purchases/lines/parse', [
        'file' => UploadedFile::fake()->createWithContent('halalas.csv', "barcode;qty;unit_cost\n8053672789012;2;38000\n"),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.lines', [['product_id' => $ctx['frame']->id, 'qty' => 2, 'unit_cost' => 38000]]);
});

it('rejects files without the needed columns, other formats and users who cannot manage purchases', function () {
    $ctx = purchaseLineImportContext();
    $url = '/api/v1/subscriber/purchases/lines/parse';
    $headers = ['Accept' => 'application/json'];

    $this->post($url, ['file' => UploadedFile::fake()->createWithContent('lines.csv', "name,qty\nClubmaster,2\n")], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'The first row must name the columns: sku or barcode, qty, and unit_cost_sar (or unit_cost in halalas).']);

    $this->post($url, ['file' => UploadedFile::fake()->createWithContent('lines.csv', "sku,qty,unit_cost_sar\n")], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'No data rows found in the file.']);

    $this->post($url, ['file' => UploadedFile::fake()->createWithContent('lines.xlsx', 'not a zip')], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'The Excel file could not be opened.']);

    $this->post($url, ['file' => UploadedFile::fake()->create('lines.pdf', 10, 'application/pdf')], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    $this->get('/api/v1/subscriber/purchases/lines/template', $headers)
        ->assertOk()
        ->assertJsonPath('data.headers', ['sku', 'barcode', 'name', 'qty', 'unit_cost_sar']);

    $viewer = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'purchase_viewer',
        'name' => 'مشاهد مشتريات',
        'is_system' => false,
        'permissions' => ['purchases.view'],
    ]);
    $ctx['owner']->forceFill(['role_id' => $viewer->id])->save();
    Sanctum::actingAs($ctx['owner']->fresh(), ['subscriber']);

    $this->post($url, ['file' => UploadedFile::fake()->createWithContent('lines.csv', "sku,qty,unit_cost_sar\nFR-RB5154,1,10\n")], $headers)
        ->assertForbidden();
});
