<?php

namespace Tests\Feature;

use App\Models\Night;
use App\Models\Setting;
use App\Models\User;
use App\Support\SpreadsheetImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SpreadsheetImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('installed', '1');
    }

    private function user(string $role, string $username): User
    {
        return User::create(['name' => ucfirst($username), 'username' => $username, 'role' => $role, 'password' => 'secret-pass-1', 'active' => true]);
    }

    /** A small workbook laid out like the bar's: labels in column A, day 1 in column B. */
    private function workbook(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wb').'.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $strings = []; $sid = function (string $s) use (&$strings) { $i = array_search($s, $strings, true); if ($i === false) { $strings[] = $s; $i = count($strings) - 1; } return $i; };
        $book = ''; $rels = ''; $i = 0;
        foreach ($sheets as $name => $rows) {
            $i++;
            $xml = '';
            foreach ($rows as $r => $cells) {
                $xml .= "<row r=\"$r\">";
                foreach ($cells as $col => $v) {
                    $ref = $col.$r;
                    $xml .= is_string($v) ? "<c r=\"$ref\" t=\"s\"><v>{$sid($v)}</v></c>" : "<c r=\"$ref\"><f>1+1</f><v>$v</v></c>";
                }
                $xml .= '</row>';
            }
            $zip->addFromString("xl/worksheets/sheet$i.xml", '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
            $book .= '<sheet name="'.htmlspecialchars($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$book.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.implode('', array_map(fn ($s) => '<si><t>'.htmlspecialchars($s).'</t></si>', $strings)).'</sst>');
        $zip->close();
        return $path;
    }

    /** November: day 1 new, day 2 duplicate of an import, day 3 changed import, day 4 entered in the app. */
    private function novemberBook(): string
    {
        return $this->workbook([
            'November 2026' => [
                1 => ['B' => 1, 'C' => 2, 'D' => 3, 'E' => 4, 'AG' => 'Total'],
                3 => ['A' => 'Income'],
                4 => ['A' => 'Food sales', 'B' => 1000, 'C' => 2000, 'D' => 3500, 'E' => 4000, 'AG' => 10500],
                6 => ['A' => 'Bar sales', 'B' => 500, 'D' => 700],
                9 => ['A' => 'Total Income', 'B' => 1500],
                11 => ['A' => 'Expenses'],
                12 => ['A' => 'Alcohol and other bar', 'B' => 200, 'E' => 300],
                19 => ['A' => 'Ice', 'C' => 100, 'E' => 50],
                35 => ['A' => 'Total', 'B' => 200],
                37 => ['A' => 'Daily X', 'B' => 1300],
                38 => ['A' => 'QR sales', 'B' => -300, 'D' => -400],
                41 => ['A' => 'Grab Food', 'B' => -250],
                42 => ['A' => 'Daily Net Cash x', 'B' => 999],
                44 => ['A' => 'Cash on Hand', 'B' => 5000],
                52 => ['A' => 'QR Bought forward Owing to Bar', 'B' => -7777],
            ],
            'Salaries Aug 2026' => [1 => ['A' => 'Name', 'B' => 5000]],
            'Template' => [4 => ['A' => 'Food sales', 'B' => 1]],
        ]);
    }

    private function seedBooks(): void
    {
        // Day 2: imported earlier, same figures. Day 3: imported earlier, now different. Day 4: entered by staff.
        $n2 = Night::create(['date' => '2026-11-02', 'status' => 'approved', 'entered_by' => SpreadsheetImport::SOURCE]);
        $n2->sales()->create(['category' => 'food', 'amount' => 2000]);
        $n2->expenses()->create(['uid' => 'a1', 'category' => 'ice', 'amount' => 100, 'needs_receipt' => false]);
        $n3 = Night::create(['date' => '2026-11-03', 'status' => 'approved', 'entered_by' => SpreadsheetImport::SOURCE, 'qr' => 400]);
        $n3->sales()->create(['category' => 'food', 'amount' => 3000]);
        $n3->sales()->create(['category' => 'bar', 'amount' => 700]);
        $n4 = Night::create(['date' => '2026-11-04', 'status' => 'submitted', 'entered_by' => 'Donut']);
        $n4->sales()->create(['category' => 'food', 'amount' => 3900]);
        $n4->expenses()->create(['uid' => 'r1', 'category' => 'alcohol', 'amount' => 120, 'receipt_path' => 'receipts/x.jpg']);
        $n4->expenses()->create(['uid' => 'r2', 'category' => 'othercost', 'amount' => 80]);
    }

    public function test_reader_matches_rows_by_label_and_ignores_notes(): void
    {
        $d = SpreadsheetImport::read($this->novemberBook());
        $this->assertSame(['November 2026'], $d['sheets']);
        $this->assertSame(['Salaries Aug 2026', 'Template'], $d['skipped']);
        $this->assertSame(['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04'], array_keys($d['nights']));
        $this->assertEquals(['inc' => ['food' => 1000, 'bar' => 500], 'exp' => ['alcohol' => 200], 'cash' => ['qr' => 300, 'grab' => 250]], $d['nights']['2026-11-01']);
        $this->assertSame([2026, 4], SpreadsheetImport::monthOf('April 26'));
        $this->assertNull(SpreadsheetImport::monthOf('Salaries July 26'));
    }

    public function test_preview_sorts_new_duplicate_changed_and_app_nights(): void
    {
        $this->seedBooks();
        $r = $this->actingAs($this->user('owner', 'ron'))->post('/api/import/preview', ['file' => new UploadedFile($this->novemberBook(), 'MFD Bar.xlsx', null, null, true)], ['Accept' => 'application/json'])->assertOk();
        $r->assertJsonPath('counts', ['new' => 1, 'update' => 1, 'same' => 1, 'conflict' => 1]);
        $rows = collect($r->json('rows'))->keyBy('date');
        $this->assertSame('new', $rows['2026-11-01']['action']);
        $this->assertSame('same', $rows['2026-11-02']['action']);
        $this->assertSame('update', $rows['2026-11-03']['action']);
        $this->assertSame([['what' => 'Food sales', 'from' => 3000, 'to' => 3500]], $rows['2026-11-03']['changes']);
        $this->assertSame('conflict', $rows['2026-11-04']['action']);
        $this->assertSame('Donut', $rows['2026-11-04']['by']);
    }

    public function test_default_import_adds_and_updates_but_keeps_app_nights(): void
    {
        $this->seedBooks();
        $owner = $this->user('owner', 'ron');
        $token = $this->actingAs($owner)->post('/api/import/preview', ['file' => new UploadedFile($this->novemberBook(), 'b.xlsx', null, null, true)], ['Accept' => 'application/json'])->json('token');
        $this->actingAs($owner)->postJson('/api/import/apply', ['token' => $token, 'dates' => ['2026-11-01', '2026-11-03']])
            ->assertOk()->assertJson(['added' => 1, 'updated' => 1, 'replaced' => 0]);

        $n1 = Night::with('sales')->whereDate('date', '2026-11-01')->first();
        $this->assertSame('approved', $n1->status);
        $this->assertEquals(250, $n1->grab);
        $this->assertEquals(1500, $n1->sales->sum('amount'));
        $this->assertEquals(3500, Night::with('sales')->whereDate('date', '2026-11-03')->first()->sales->firstWhere('category', 'food')->amount);
        $this->assertEquals(3900, Night::with('sales')->whereDate('date', '2026-11-04')->first()->sales->sum('amount'));

        // The preview is used up, and running the same file again finds only duplicates for the imported nights.
        $this->actingAs($owner)->postJson('/api/import/apply', ['token' => $token, 'dates' => []])->assertStatus(410);
        $again = $this->actingAs($owner)->post('/api/import/preview', ['file' => new UploadedFile($this->novemberBook(), 'b.xlsx', null, null, true)], ['Accept' => 'application/json']);
        $again->assertJsonPath('counts', ['new' => 0, 'update' => 0, 'same' => 3, 'conflict' => 1]);
        $this->assertSame(1, Night::whereDate('date', '2026-11-01')->count());
    }

    public function test_ticked_app_night_is_replaced_and_receipt_lines_kept(): void
    {
        $this->seedBooks();
        $owner = $this->user('owner', 'ron');
        $token = $this->actingAs($owner)->post('/api/import/preview', ['file' => new UploadedFile($this->novemberBook(), 'b.xlsx', null, null, true)], ['Accept' => 'application/json'])->json('token');
        $this->actingAs($owner)->postJson('/api/import/apply', ['token' => $token, 'dates' => ['2026-11-04']])->assertOk()->assertJson(['added' => 0, 'replaced' => 1]);

        $n = Night::with(['sales', 'expenses'])->whereDate('date', '2026-11-04')->first();
        $this->assertSame('approved', $n->status);
        $this->assertSame('Donut', $n->entered_by);
        $this->assertEquals(4000, $n->sales->sum('amount'));
        $this->assertEquals(['alcohol' => 300.0, 'ice' => 50.0], $n->expenses->groupBy('category')->map(fn ($g) => (float) $g->sum('amount'))->sortKeys()->all());
        $this->assertNotNull($n->expenses->firstWhere('uid', 'r1'));      // receipt photo line stays
        $this->assertNull($n->expenses->firstWhere('uid', 'r2'));         // plain line replaced
        $this->assertDatabaseHas('activities', ['who' => 'Ron', 'text' => 'imported the spreadsheet: 1 replaced']);
    }

    public function test_only_the_owner_can_import_and_only_excel_files(): void
    {
        $file = fn () => ['file' => new UploadedFile($this->novemberBook(), 'b.xlsx', null, null, true)];
        $this->actingAs($this->user('manager', 'q'))->post('/api/import/preview', $file(), ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->user('staff', 'donut'))->post('/api/import/preview', $file(), ['Accept' => 'application/json'])->assertForbidden();

        $owner = $this->user('owner', 'ron');
        $csv = UploadedFile::fake()->createWithContent('nights.csv', "a,b\n1,2");
        $this->actingAs($owner)->post('/api/import/preview', ['file' => $csv], ['Accept' => 'application/json'])->assertStatus(422);
        $fakeX = UploadedFile::fake()->createWithContent('broken.xlsx', 'not a zip');
        $this->actingAs($owner)->post('/api/import/preview', ['file' => $fakeX], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('message', 'That file isn’t an Excel workbook. Save it as .xlsx and try again.');
    }
}
