<?php

namespace LaraSlice\Slices\DataImport\Services;

use LaraSlice\Slices\DataImport\Exceptions\DataImportException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal XLSX reader over the framework's existing XLSX stack
 * (the same ZipArchive + worksheet-XML format XlsxWriter
 * writes — no new packages). Supports the cell shapes real
 * exports use: inline strings (t="inlineStr"), shared strings
 * (t="s"), native numbers, and plain string cells (t="str").
 *
 * @return-shape list<array<string, mixed>> rows keyed by the
 *               header row's values, in file order.
 */
class XlsxReader
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw DataImportException::validation('dataimport.invalid_input', 'That file is not a readable XLSX workbook.');
        }
        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = simplexml_load_string($sharedXml);
            if ($sx !== false) {
                foreach ($sx->children() as $si) {
                    $shared[] = self::richText($si);
                }
            }
        }
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) {
            throw DataImportException::validation('dataimport.invalid_input', 'That workbook has no first worksheet.');
        }
        $sheet = simplexml_load_string($sheetXml);
        if ($sheet === false) {
            throw DataImportException::validation('dataimport.invalid_input', 'That worksheet is not readable XML.');
        }

        $grid = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $col = self::columnIndex(preg_replace('/\d+/', '', $ref) ?? '');
                $type = (string) $cell['t'];
                if ($type === 'inlineStr') {
                    $value = isset($cell->is) ? self::richText($cell->is) : '';
                } elseif ($type === 's') {
                    $value = $shared[(int) $cell->v] ?? '';
                } else {
                    $raw = isset($cell->v) ? (string) $cell->v : '';
                    $value = ($type === '' && is_numeric($raw))
                        ? (str_contains($raw, '.') ? (float) $raw : (int) $raw)
                        : $raw;
                }
                $cells[$col] = $value;
            }
            if ($cells !== []) {
                ksort($cells);
                $grid[] = $cells;
            }
        }
        if ($grid === []) {
            return [];
        }
        $headers = $grid[0];
        $rows = [];
        foreach (array_slice($grid, 1) as $cells) {
            $row = [];
            foreach ($headers as $col => $header) {
                $row[(string) $header] = $cells[$col] ?? null;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private static function richText(SimpleXMLElement $node): string
    {
        $text = '';
        if (isset($node->t)) {
            $text .= (string) $node->t;
        }
        foreach ($node->r as $run) {
            if (isset($run->t)) {
                $text .= (string) $run->t;
            }
        }

        return $text;
    }

    private static function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $index = $index * 26 + (ord($ch) - 64);
        }

        return $index;
    }
}
