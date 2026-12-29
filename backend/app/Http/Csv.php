<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lists that open in Excel, with Bangla names intact. */
final class Csv
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<string|int|null>>  $rows
     */
    public static function download(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $header, escape: '');

            foreach ($rows as $row) {
                fputcsv($file, array_map(self::cell(...), $row), escape: '');
            }

            fclose($file);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function money(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    /** Stops spreadsheets from running a name that looks like a formula. */
    private static function cell(string|int|null $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) && ! is_numeric($text) ? "'{$text}" : $text;
    }
}
