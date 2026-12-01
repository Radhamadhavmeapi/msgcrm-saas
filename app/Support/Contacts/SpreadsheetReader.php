<?php

namespace App\Support\Contacts;

use DateTimeInterface;
use Generator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/** Streams rows (arrays of strings) from a CSV or XLSX file, first sheet only. */
class SpreadsheetReader
{
    /** @return Generator<int, list<string>> 1-based row number => cells */
    public static function rows(string $path, string $extension): Generator
    {
        $reader = strtolower($extension) === 'xlsx'
            ? new XlsxReader
            : new CsvReader(new CsvOptions(FIELD_DELIMITER: self::delimiter($path)));
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $n = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $n++;
                    yield $n => array_map(fn ($v) => match (true) {
                        $v instanceof DateTimeInterface => $v->format('Y-m-d'),
                        is_float($v) && floor($v) === $v && abs($v) < 1e15 => sprintf('%.0f', $v),
                        default => trim((string) $v),
                    }, $row->toArray());
                }
                break;
            }
        } finally {
            $reader->close();
        }
    }

    /** @return array{headers: list<string>, sample: list<list<string>>, total: int} */
    public static function preview(string $path, string $extension, int $sampleRows = 5): array
    {
        $headers = [];
        $sample = [];
        $total = 0;

        foreach (self::rows($path, $extension) as $i => $cells) {
            if ($i === 1) {
                $headers = $cells;

                continue;
            }
            if (array_filter($cells, fn ($c) => $c !== '') === []) {
                continue;
            }
            $total++;
            if (count($sample) < $sampleRows) {
                $sample[] = $cells;
            }
        }

        return ['headers' => $headers, 'sample' => $sample, 'total' => $total];
    }

    private static function delimiter(string $path): string
    {
        $line = (string) fgets(fopen($path, 'r') ?: throw new \RuntimeException('Unreadable file'));
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
