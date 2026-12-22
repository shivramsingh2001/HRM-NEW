<?php

namespace Tests\Unit\Support;

use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/** SpreadsheetWriter dropdowns, hidden sheets and named ranges (employee import template). No DB. */
class SpreadsheetDropdownTest extends TestCase
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @var string[] */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function template(): string
    {
        $lists = [['Role', 'State', 'City_1', 'City_2'], ['Employee', 'BIHAR', 'PATNA', 'MUMBAI'], ['Manager', "MAHARASHTRA", 'GAYA', ''], ['HR', '', '', '']];

        return $this->files[] = (new SpreadsheetWriter())->write([
            'Employees' => [['Name', 'Role', 'Gender', 'State', 'City'], ['Rahul', 'Employee', 'Male', 'BIHAR', 'PATNA']],
            'Lists' => $lists,
        ], [
            'hidden' => ['Lists'],
            'names' => [
                'Roles' => SpreadsheetWriter::listRange('Lists', 0, 2, 4),
                'States' => SpreadsheetWriter::listRange('Lists', 1, 2, 3),
                'City_1' => SpreadsheetWriter::listRange('Lists', 2, 2, 3),
            ],
            'dropdowns' => ['Employees' => [
                ['range' => 'B2:B1001', 'source' => 'Roles'],
                ['range' => 'C2:C1001', 'source' => ['Male', 'Female', 'Other'], 'error' => 'Pick "Male", Female or Other.'],
                ['range' => 'D2:D1001', 'source' => '=States'],
                ['range' => 'E2:E1001', 'source' => 'INDIRECT("City_"&D2)'],
            ]],
        ]);
    }

    private function part(string $path, string $name): SimpleXMLElement
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $xml = $zip->getFromName($name);
        $zip->close();
        $this->assertNotFalse($xml, "{$name} missing");
        $doc = simplexml_load_string($xml); // fails on malformed XML
        $this->assertNotFalse($doc);
        $doc->registerXPathNamespace('m', self::NS);

        return $doc;
    }

    public function test_list_range_builds_absolute_reference(): void
    {
        $this->assertSame("'Lists'!\$A\$2:\$A\$4", SpreadsheetWriter::listRange('Lists', 0, 2, 4));
        $this->assertSame("'Bob''s'!\$AB\$2:\$AB\$2", SpreadsheetWriter::listRange("Bob's", 27, 2, 1)); // empty list → one cell
    }

    public function test_dropdowns_hidden_sheet_and_named_ranges_are_written(): void
    {
        $path = $this->template();

        $wb = $this->part($path, 'xl/workbook.xml');
        $sheets = $wb->xpath('//m:sheets/m:sheet');
        $this->assertSame('Employees', (string) $sheets[0]['name']);
        $this->assertSame('', (string) $sheets[0]['state']);
        $this->assertSame('hidden', (string) $sheets[1]['state']);
        $names = [];
        foreach ($wb->xpath('//m:definedNames/m:definedName') as $n) {
            $names[(string) $n['name']] = (string) $n;
        }
        $this->assertSame("'Lists'!\$A\$2:\$A\$4", $names['Roles']);
        $this->assertSame("'Lists'!\$C\$2:\$C\$3", $names['City_1']);

        $dv = $this->part($path, 'xl/worksheets/sheet1.xml')->xpath('//m:dataValidations/m:dataValidation');
        $this->assertCount(4, $dv);
        $got = [];
        foreach ($dv as $d) {
            $this->assertSame('list', (string) $d['type']);
            $this->assertSame('1', (string) $d['allowBlank']);
            $this->assertSame('stop', (string) $d['errorStyle']);
            $got[(string) $d['sqref']] = (string) $d->formula1;
        }
        $this->assertSame([
            'B2:B1001' => 'Roles',
            'C2:C1001' => '"Male,Female,Other"',
            'D2:D1001' => 'States',
            'E2:E1001' => 'INDIRECT("City_"&D2)',
        ], $got);
        $this->assertSame('Pick "Male", Female or Other.', (string) $dv[1]['error']);

        // the sheet with dropdowns has none on the hidden one
        $this->assertSame([], $this->part($path, 'xl/worksheets/sheet2.xml')->xpath('//m:dataValidations'));
    }

    public function test_reader_still_reads_only_the_first_sheet(): void
    {
        $this->assertSame(
            [['Name', 'Role', 'Gender', 'State', 'City'], ['Rahul', 'Employee', 'Male', 'BIHAR', 'PATNA']],
            (new SpreadsheetReader())->readXlsx($this->template())
        );
    }

    public function test_plain_write_is_unchanged(): void
    {
        $path = $this->files[] = (new SpreadsheetWriter())->write(['A' => [['x']]]);
        $this->assertSame([], $this->part($path, 'xl/workbook.xml')->xpath('//m:definedNames'));
        $this->assertSame([], $this->part($path, 'xl/worksheets/sheet1.xml')->xpath('//m:dataValidations'));
    }

    /** @return array<string,array{0:array<string,mixed>,1:string}> */
    public static function badOptions(): array
    {
        return [
            'first sheet hidden' => [['hidden' => ['Employees']], 'first sheet cannot be hidden'],
            'unknown hidden sheet' => [['hidden' => ['Nope']], 'Unknown sheet: Nope'],
            'unknown dropdown sheet' => [['dropdowns' => ['Nope' => []]], 'Unknown sheet: Nope'],
            'name like a cell' => [['names' => ['AB12' => "'Lists'!\$A\$1"]], 'Invalid range name'],
            'name with space' => [['names' => ['My List' => "'Lists'!\$A\$1"]], 'Invalid range name'],
            'bad range' => [['dropdowns' => ['Employees' => [['range' => 'b2', 'source' => 'Roles']]]], 'Invalid dropdown range'],
            'comma in value' => [['dropdowns' => ['Employees' => [['range' => 'B2', 'source' => ['a,b']]]]], 'cannot contain a comma'],
            'empty list' => [['dropdowns' => ['Employees' => [['range' => 'B2', 'source' => []]]]], '1-255 characters'],
            'list too long' => [['dropdowns' => ['Employees' => [['range' => 'B2', 'source' => array_fill(0, 60, 'abcde')]]]], '1-255 characters'],
            'blank source' => [['dropdowns' => ['Employees' => [['range' => 'B2', 'source' => ' = ']]]], 'needs a source'],
        ];
    }

    /** @dataProvider badOptions */
    public function test_bad_options_are_refused_before_writing(array $options, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        (new SpreadsheetWriter())->write(['Employees' => [['Name']], 'Lists' => [['x']]], $options);
    }

    public function test_text_columns_get_the_text_style(): void
    {
        $path = $this->files[] = (new SpreadsheetWriter())->write(['A' => [['Name', 'Account'], ['x', '0012345678901234567']]], ['text' => ['A' => [1]]]);
        $sheet = $this->part($path, 'xl/worksheets/sheet1.xml');
        $cols = $sheet->xpath('//m:cols/m:col');
        $this->assertSame(['', '2'], [(string) $cols[0]['style'], (string) $cols[1]['style']]);
        $this->assertSame('2', (string) $sheet->xpath('//m:c[@r="B2"]')[0]['s']);
        $this->assertSame('1', (string) $sheet->xpath('//m:c[@r="B1"]')[0]['s']); // header stays bold
        $this->assertSame([['Name', 'Account'], ['x', '0012345678901234567']], (new SpreadsheetReader())->readXlsx($path));

        $this->expectExceptionMessage('Unknown sheet: Nope');
        (new SpreadsheetWriter())->write(['A' => [['x']]], ['text' => ['Nope' => [0]]]);
    }
}
