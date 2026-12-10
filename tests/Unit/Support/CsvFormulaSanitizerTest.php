<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Unit\Support;

use LaraSlice\Support\CsvFormulaSanitizer;
use LaraSlice\Support\XlsxWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spreadsheet formula-injection neutralisation (audit B9):
 * record data starting with =, +, -, @ — or hidden behind
 * leading whitespace / a tab / a CR — must be prefixed with
 * a single quote before any spreadsheet application sees it,
 * while benign strings and typed numbers pass through
 * untouched.
 */
final class CsvFormulaSanitizerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function payloadProvider(): array
    {
        return [
            'equals formula' => ['=2+5+cmd|...', "'=2+5+cmd|..."],
            'plus formula' => ['+SUM(1+1)', "'+SUM(1+1)"],
            'minus formula' => ['-2+3', "'-2+3"],
            'at formula' => ['@2+5', "'@2+5"],
            'tab-prefixed' => ["\t=cmd", "'\t=cmd"],
            'cr-prefixed' => ["\r=cmd", "'\r=cmd"],
            'tab only prefix' => ["\thello", "'\thello"],
            'leading space' => [' =cmd', "' =cmd"],
            'leading spaces then plus' => ['  +cmd', "'  +cmd"],
        ];
    }

    #[DataProvider('payloadProvider')]
    public function test_payload_cells_are_neutralised(string $payload, string $expected): void
    {
        $this->assertSame($expected, CsvFormulaSanitizer::sanitize($payload));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function benignProvider(): array
    {
        return [
            'trigger mid-string' => ['a=b'],
            'plain text' => ['hello'],
            'at mid-string' => ['user@example.com'],
            'minus mid-string' => ['well-being'],
            'equals after text' => ['total = 5'],
            'empty string' => [''],
            'whitespace only' => ['   '],
            'already quoted' => ["'=cmd"],
        ];
    }

    #[DataProvider('benignProvider')]
    public function test_benign_strings_are_unchanged(string $value): void
    {
        $this->assertSame($value, CsvFormulaSanitizer::sanitize($value));
    }

    public function test_typed_non_strings_pass_through_untouched(): void
    {
        $this->assertSame(42, CsvFormulaSanitizer::sanitize(42));
        // A negative NUMBER stays a number — it is not a formula.
        $this->assertSame(-5, CsvFormulaSanitizer::sanitize(-5));
        $this->assertSame(-5.5, CsvFormulaSanitizer::sanitize(-5.5));
        $this->assertSame(0, CsvFormulaSanitizer::sanitize(0));
        $this->assertSame(true, CsvFormulaSanitizer::sanitize(true));
        $this->assertSame(null, CsvFormulaSanitizer::sanitize(null));
    }

    public function test_sanitize_row_preserves_keys_and_neutralises_each_cell(): void
    {
        $row = CsvFormulaSanitizer::sanitizeRow(['name' => '=cmd', 'note' => 'a=b', 'qty' => 42, 'delta' => -5]);

        $this->assertSame(['name' => "'=cmd", 'note' => 'a=b', 'qty' => 42, 'delta' => -5], $row);
    }

    public function test_written_csv_cells_are_neutralised_and_benign_cells_unchanged(): void
    {
        // The exact write pattern the runtime CSV path uses
        // (importTemplate): every row goes through sanitizeRow
        // before fputcsv.
        $rows = [
            ['=2+5+cmd|...', '+SUM(1+1)', '-2+3', '@2+5'],
            ["\t=cmd", "\r=cmd", ' =cmd', 'a=b'],
            ['hello', 42, -5, 'user@example.com'],
        ];

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, CsvFormulaSanitizer::sanitizeRow($row));
        }
        rewind($stream);

        $written = [];
        while (($line = fgetcsv($stream)) !== false) {
            $written[] = $line;
        }
        fclose($stream);

        $this->assertSame("'=2+5+cmd|...", $written[0][0]);
        $this->assertSame("'+SUM(1+1)", $written[0][1]);
        $this->assertSame("'-2+3", $written[0][2]);
        $this->assertSame("'@2+5", $written[0][3]);
        $this->assertSame("'\t=cmd", $written[1][0]);
        $this->assertSame("'\r=cmd", $written[1][1]);
        $this->assertSame("' =cmd", $written[1][2]);
        $this->assertSame('a=b', $written[1][3]);
        $this->assertSame('hello', $written[2][0]);
        $this->assertSame('42', $written[2][1]);
        $this->assertSame('-5', $written[2][2]);
        $this->assertSame('user@example.com', $written[2][3]);
    }

    public function test_export_workbook_neutralises_payload_cells_and_keeps_numbers_numeric(): void
    {
        // XlsxWriter is the writer behind BaseSliceWebController::export().
        $bytes = XlsxWriter::build(
            ['Name', 'Qty', 'Delta'],
            [
                ['=2+5+cmd|...', 42, -5],
                ['+SUM(1+1)', 'a=b', '-2+3'],
                ['@2+5', ' =cmd', "\t=cmd"],
            ]
        );

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmp));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsString("'=2+5+cmd|...", $sheet);
        $this->assertStringContainsString("'+SUM(1+1)", $sheet);
        $this->assertStringContainsString("'-2+3", $sheet);
        $this->assertStringContainsString("'@2+5", $sheet);
        $this->assertStringContainsString("' =cmd", $sheet);
        $this->assertStringContainsString("'\t=cmd", $sheet);
        // Benign values are written exactly as given.
        $this->assertStringContainsString('>a=b<', $sheet);
        // Typed numbers stay native numeric cells.
        $this->assertStringContainsString('<v>42</v>', $sheet);
        $this->assertStringContainsString('<v>-5</v>', $sheet);
    }
}
