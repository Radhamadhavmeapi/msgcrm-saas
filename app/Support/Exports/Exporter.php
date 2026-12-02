<?php

namespace App\Support\Exports;

use App\Models\User;

/**
 * One kind of export. Subclasses describe the rows; Exports::write() turns them into CSV / XLSX
 * (or a custom file for transcripts). Runs inside the workspace context of the export.
 */
abstract class Exporter
{
    /** @param array<string, mixed> $params */
    public function __construct(protected array $params = []) {}

    /** Formats this export offers, the first is the default. @return list<string> */
    public function formats(): array
    {
        return ['csv', 'xlsx'];
    }

    abstract public function title(): string;

    /** File name without extension. */
    abstract public function filename(): string;

    /** Rough row count: small exports download straight away, large ones run in the background. */
    abstract public function estimate(): int;

    /** @return list<string> */
    abstract public function columns(): array;

    /** @return iterable<int, list<mixed>> */
    abstract public function rows(): iterable;

    /** Extra XLSX sheets, e.g. a summary. @return array<string, array{columns: list<string>, rows: iterable<int, list<mixed>>}> */
    public function extraSheets(): array
    {
        return [];
    }

    /** Custom writer (PDF / TXT): return true when the file was written. */
    public function writeCustom(string $format, string $path): bool
    {
        return false;
    }

    public function authorize(User $user): bool
    {
        return true;
    }

    /** Slow sources (live WhatsApp calls) always run in the background. */
    public function alwaysQueued(): bool
    {
        return false;
    }
}
