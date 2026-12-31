<?php

namespace Tests\Feature\Sales;

use App\Models\Contact;
use App\Models\Estimate;
use App\Models\Item;
use App\Models\State;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use ZipArchive;

class SalesOrderImportTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    /** A made-up order in the Tally print layout: headings over two rows, a pack-priced row, a row without GST. */
    private function rows(array $changes = []): array
    {
        return array_replace([
            1 => ['F' => 'SALES ORDER'],
            3 => ['A' => 'DEMO TRADERS', 'G' => 'Voucher No.', 'J' => 'Dated'],
            4 => ['A' => '1 Demo Street', 'G' => 'SO/1', 'J' => '26-Dec-26'],
            9 => ['A' => 'GSTIN/UIN: 33ABCDE1234F1Z5'],
            10 => ['A' => 'State Name : Tamil Nadu, Code : 33'],
            12 => ['A' => 'Buyer (Bill to)'],
            13 => ['A' => 'Demo Buyer'],
            15 => ['A' => 'State Name :', 'D' => 'Kerala, Code : 32'],
            16 => ['A' => 'Sl', 'B' => 'Description of Goods', 'H' => 'HSN/SAC', 'I' => 'GST', 'J' => 'Quantity', 'L' => 'Rate', 'M' => 'per', 'N' => 'Disc. %', 'O' => 'Amount'],
            17 => ['A' => 'No.', 'I' => 'Rate', 'J' => 'To Ship', 'K' => 'To Bill'],
            18 => ['A' => 1, 'B' => 'Demo Notebook', 'H' => 48202000, 'I' => 0, 'J' => 9, 'K' => 6, 'L' => 40.6, 'M' => 'PCS', 'O' => 243.6],
            19 => ['A' => 2, 'B' => 'Demo Pen', 'H' => 96081099, 'I' => 18, 'J' => 50, 'K' => 50, 'L' => 7.5, 'M' => 'PKT', 'N' => 15.25, 'O' => 317.81],
            20 => ['B' => 'Demo Paper', 'J' => '1 Packet', 'K' => '100 pcs', 'L' => 94.5, 'M' => 'SET', 'N' => 15.25, 'O' => 843.79],
            22 => ['O' => 561.41],
            23 => ['C' => 'CGST', 'O' => 28.6],
            24 => ['C' => 'SGST', 'O' => 28.6],
            25 => ['C' => 'Rounding Off', 'O' => 0.39],
            27 => ['B' => 'Total', 'O' => 619],
            29 => ['A' => 'Amount Chargeable (in words)'],
        ], $changes);
    }

    private function xlsx(array $rows, string $name = 'order.xls'): UploadedFile
    {
        $strings = [];
        $sheet = '';
        foreach ($rows as $n => $cells) {
            $sheet .= "<row r=\"{$n}\">";
            foreach ($cells as $column => $value) {
                if (is_string($value)) {
                    $strings[] = '<si><t>'.htmlspecialchars($value).'</t></si>';
                    $sheet .= "<c r=\"{$column}{$n}\" t=\"s\"><v>".(count($strings) - 1).'</v></c>';
                } else {
                    $sheet .= "<c r=\"{$column}{$n}\"><v>{$value}</v></c>";
                }
            }
            $sheet .= '</row>';
        }
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', "<workbook {$ns} xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"A\" sheetId=\"1\" r:id=\"rId7\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Target="worksheets/orders.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', "<sst {$ns}>".implode('', $strings).'</sst>');
        $zip->addFromString('xl/worksheets/orders.xml', "<worksheet {$ns}><sheetData>{$sheet}</sheetData></worksheet>");
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function payload(array $changes = []): array
    {
        $line = ['hsn_sac' => '48202000', 'unit' => 'PCS', 'quantity' => '6', 'rate' => '40.6', 'discount_percent' => '0', 'tax_preference' => 'nil_rated', 'tax_rate_id' => null];

        return array_merge([
            'contact_id' => '',
            'new_customer_name' => 'Demo Buyer',
            'place_of_supply_id' => State::where('gst_code', '33')->value('id'),
            'reference' => 'SO/1',
            'estimate_date' => '2026-12-26',
            'expiry_date' => '2027-01-10',
            'add_items' => true,
            'lines' => [
                ['name' => 'Demo Notebook'] + $line,
                ['name' => 'Demo Pen', 'hsn_sac' => '96081099', 'unit' => 'PKT', 'quantity' => '50', 'rate' => '7.5', 'discount_percent' => '15.25', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)] + $line,
                ['name' => 'demo notebook', 'quantity' => '1'] + $line,
            ],
        ], $changes);
    }

    public function test_the_preview_reads_the_order_and_saves_nothing(): void
    {
        $kerala = State::where('gst_code', '32')->value('id');

        $this->post('/estimates/import', ['file' => $this->xlsx($this->rows())])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('estimates/import')
                ->where('order.reference', 'SO/1')
                ->where('order.date', '2026-12-26')
                ->where('order.buyer', 'Demo Buyer')
                ->where('order.place_of_supply_id', $kerala)
                ->where('order.other_company', false)
                ->where('order.already_imported', null)
                ->where('order.totals', ['subtotal' => '561.41', 'tax' => '57.2', 'total' => '619'])
                ->has('order.lines', 3)
                ->where('order.lines.0.row', 18)
                ->where('order.lines.0.quantity', '6') // "To Bill", not "To Ship"
                ->where('order.lines.0.rate', '40.6')
                ->where('order.lines.0.tax_preference', 'nil_rated')
                ->where('order.lines.1.tax_rate_id', $this->rateId(18))
                ->where('order.lines.1.discount_percent', '15.25')
                ->where('order.lines.2.quantity', '100')
                ->where('order.lines.2.gst_rate', null)
                ->where('order.lines.2.tax_preference', null)
                ->where('order.lines.2.file_amount', '843.79'));

        $this->assertSame([0, 0, 0], [Estimate::count(), Item::count(), Contact::count()]);
    }

    public function test_the_preview_warns_about_another_company_and_a_repeated_reference(): void
    {
        $this->post('/estimates/import/save', $this->payload())->assertSessionHasNoErrors();
        $number = Estimate::sole()->estimate_number;

        $this->post('/estimates/import', ['file' => $this->xlsx($this->rows([9 => ['A' => 'GSTIN/UIN: 29ABCDE1234F1Z5']]))])
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.other_company', true)
                ->where('order.already_imported', $number)
                ->where('order.contact_id', Contact::sole()->id)
                ->where('order.lines.0.is_new', false)
                ->where('order.lines.2.is_new', true));
    }

    public function test_a_simple_table_with_one_heading_row_and_an_excel_date_is_read(): void
    {
        $this->post('/estimates/import', ['file' => $this->xlsx([
            1 => ['A' => 'Date'],
            2 => ['A' => 46382],
            4 => ['A' => 'Item', 'B' => 'Qty', 'C' => 'Rate', 'D' => 'GST %'],
            5 => ['A' => 'Demo Ruler', 'B' => 2, 'C' => 4.5999999999999996, 'D' => '12%'],
        ], 'simple.xlsx')])
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.date', '2026-12-26')
                ->has('order.lines', 1)
                ->where('order.lines.0.rate', '4.6')
                // 12% is not one of the company's rates, so it is left for the user to choose.
                ->where('order.lines.0.tax_preference', 'taxable')
                ->where('order.lines.0.tax_rate_id', null));
    }

    public function test_files_that_cannot_be_read_are_refused_with_a_reason(): void
    {
        $upload = fn (UploadedFile $file) => $this->from('/estimates/import')->post('/estimates/import', ['file' => $file]);

        $upload(UploadedFile::fake()->createWithContent('a.xls', "\xD0\xCF\x11\xE0 old"))->assertSessionHasErrors('file');
        $this->assertStringContainsString('Excel 97-2003', session('errors')->first('file'));
        $upload(UploadedFile::fake()->createWithContent('a.xlsx', 'hello'))->assertSessionHasErrors('file');
        $upload(UploadedFile::fake()->createWithContent('a.csv', 'a,b'))->assertSessionHasErrors('file');
        $upload($this->xlsx([1 => ['A' => 'Nothing here']]))->assertSessionHasErrors('file');
        $upload($this->xlsx([1 => ['A' => 'Item', 'B' => 'Qty', 'C' => 'Rate']]))->assertSessionHasErrors('file');
    }

    public function test_saving_creates_the_customer_items_units_and_a_draft_estimate(): void
    {
        $this->post('/estimates/import/save', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('estimates.show', Estimate::sole()));

        $estimate = Estimate::sole()->load('items');
        $this->assertSame('draft', $estimate->status);
        $this->assertSame('SO/1', $estimate->reference);
        $this->assertSame('Demo Buyer', $estimate->customer_name);
        // 243.60 + 317.81 + 40.60, with 9% + 9% on the pen only.
        $this->assertSame(['602.01', '28.60', '28.60', '659.21'], [$estimate->subtotal, $estimate->cgst_total, $estimate->sgst_total, $estimate->total]);

        $this->assertSame(['Demo Notebook', 'Demo Pen'], Item::orderBy('name')->pluck('name')->all());
        $this->assertSame($estimate->items[0]->item_id, $estimate->items[2]->item_id);
        $this->assertSame('Pcs', Item::where('name', 'Demo Notebook')->sole()->unit->name);
        $this->assertSame('PAC', Unit::where('name', 'Pkt')->sole()->uqc);
        $this->assertSame($this->admin->current_company_id, Item::first()->company_id);
    }

    public function test_an_existing_item_and_customer_are_used_and_not_changed(): void
    {
        $customer = $this->customer();
        $item = Item::factory()->create(['company_id' => $this->admin->current_company_id, 'name' => 'DEMO PEN', 'selling_price' => 99]);

        $this->post('/estimates/import/save', $this->payload(['contact_id' => $customer->id, 'new_customer_name' => '', 'add_items' => false]))
            ->assertSessionHasNoErrors();

        $lines = Estimate::sole()->items;
        $this->assertSame([null, $item->id, null], $lines->pluck('item_id')->all());
        $this->assertSame('7.50', $lines[1]->rate);
        $this->assertSame('99.00', $item->fresh()->selling_price);
        $this->assertSame([1, 1], [Item::count(), Contact::count()]);
    }

    public function test_a_wrong_row_stops_the_whole_import(): void
    {
        $payload = $this->payload();
        $payload['lines'][1]['tax_rate_id'] = null;
        $payload['lines'][2]['hsn_sac'] = '48202';

        $this->post('/estimates/import/save', $payload)->assertSessionHasErrors(['lines.1.tax_rate_id', 'lines.2.hsn_sac']);

        $this->assertSame([0, 0, 0], [Estimate::count(), Item::count(), Contact::count()]);
    }

    public function test_a_customer_of_another_company_cannot_be_used(): void
    {
        $other = Contact::factory()->create(['company_id' => User::factory()->withCompany()->create()->current_company_id]);

        $this->post('/estimates/import/save', $this->payload(['contact_id' => $other->id]))->assertSessionHasErrors('contact_id');
    }

    public function test_permissions_are_required(): void
    {
        $viewer = $this->memberWithRole('Accountant');
        $role = $viewer->roles()->first();
        $role->revokePermissionTo(['customers.create', 'items.create']);
        $this->actingAs($viewer->fresh());

        $this->post('/estimates/import/save', $this->payload())->assertForbidden();

        $role->revokePermissionTo('estimates.create');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer->fresh())->get('/estimates/import')->assertForbidden();
    }
}
