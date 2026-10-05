<?php

namespace Modules\Finance\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV building, parsing and download helpers for accounting exports and statement imports.
 */
final class Csv
{
    /**
     * @param list<string> $headers
     * @param iterable<array<int|string, mixed>> $rows
     */
    public static function build(array $headers, iterable $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn ($v) => is_bool($v) ? ($v ? 'Yes' : 'No') : (string) ($v ?? ''), array_values($row)), ',', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @param list<string> $headers
     * @param iterable<array<int|string, mixed>> $rows
     */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $csv = self::build($headers, $rows);

        return response()->streamDownload(fn () => print($csv), $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Parse CSV text into associative rows keyed by normalised header (lower case, single spaces).
     *
     * @return list<array<string, string>>
     */
    public static function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents; // strip UTF-8 BOM
        $lines = preg_split('/\r\n|\r|\n/', trim($contents)) ?: [];

        if ($lines === [] || trim($lines[0]) === '') {
            return [];
        }

        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $headers = array_map(
            fn ($h) => preg_replace('/\s+/', ' ', strtolower(trim((string) $h))),
            str_getcsv(array_shift($lines), $delimiter, '"', ''),
        );

        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $values = str_getcsv($line, $delimiter, '"', '');
            $row = [];

            foreach ($headers as $i => $header) {
                $row[$header] = trim((string) ($values[$i] ?? ''));
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** Plain number for CSV cells: 2 decimals, no thousands separator. */
    public static function amount(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
