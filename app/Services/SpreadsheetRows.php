<?php

namespace App\Services;

/** Reads an uploaded .xlsx, .csv, .tsv or semicolon file into rows of strings. */
class SpreadsheetRows
{
    /** @return array<int, array<int, string>> */
    public static function read(string $path): array
    {
        return XlsxReader::looksLikeXlsx($path) ? (new XlsxReader)->toRows($path) : self::delimited($path);
    }

    private static function delimited(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('could not open the uploaded file');
        }

        // Strip a UTF-8 BOM if Excel added one, otherwise the first header never matches.
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $delimiter = self::delimiter($path);
        $rows = [];
        while (($line = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($line !== [null]) {
                $rows[] = array_map(fn ($v) => (string) $v, $line);
            }
        }
        fclose($handle);

        return $rows;
    }

    /** Guess the delimiter so tab- and semicolon-separated exports work too. */
    private static function delimiter(string $path): string
    {
        $firstLine = strtok((string) file_get_contents($path, false, null, 0, 4096), "\n") ?: '';
        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }
}
