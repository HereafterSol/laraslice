<?php

namespace LaraSlice\Support;

/**
 * Spreadsheet formula-injection neutralisation (audit B9).
 *
 * Spreadsheet applications (Excel, Sheets, LibreOffice) execute
 * a cell as a formula when its text begins with =, +, - or @ —
 * including variants hidden behind leading whitespace, a tab or
 * a carriage return. Record data is attacker-controllable (a
 * name or note typed into a form lands in an export), so every
 * runtime path that writes record data to a spreadsheet format
 * routes its cells through here first.
 *
 * The mitigation is the standard OWASP one: prefix the cell
 * with a single quote, which forces the value to be treated as
 * text while displaying (almost) identically. Only the START
 * of a string cell matters — values that merely contain those
 * characters mid-string, and every non-string value (numbers,
 * booleans, null), pass through untouched.
 */
final class CsvFormulaSanitizer
{
    /**
     * Neutralise one cell value. Non-strings are returned
     * as-is, so a typed number (e.g. the integer -5) stays a
     * number in the written file.
     */
    public static function sanitize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        // Tab / CR-prefixed cells are executed as formulas by
        // some spreadsheet applications even without a trigger
        // character after them.
        if ($value[0] === "\t" || $value[0] === "\r") {
            return "'".$value;
        }

        // Optional leading whitespace must not hide the trigger:
        // " =cmd" is still a formula to a spreadsheet parser.
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Neutralise every cell of one row, preserving keys.
     *
     * @param  array<mixed>  $row
     * @return array<mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(fn ($value) => self::sanitize($value), $row);
    }
}
