<?php

namespace App\Support\Exports;

use App\Jobs\RunExport;
use App\Models\Export;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Notify;
use App\Support\SpreadsheetSafe;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Export registry + runner: inline download for small exports, queued job + bell notification for large ones. */
class Exports
{
    /** Rows above this run in the background. */
    public const INLINE_LIMIT = 5000;

    public const KINDS = [
        'deals' => DealsExport::class,
        'group_members' => GroupMembersExport::class,
        'campaign' => CampaignExport::class,
        'transcript' => TranscriptExport::class,
        'audit_logs' => AuditLogsExport::class,
        'invoice_register' => InvoiceRegisterExport::class,
        'gst_summary' => GstSummaryExport::class,
        'marketing_leads' => MarketingLeadsExport::class,
    ];

    /** @param array<string, mixed> $params */
    public static function make(string $kind, array $params = []): Exporter
    {
        $class = self::KINDS[$kind] ?? throw new InvalidArgumentException("Unknown export {$kind}");

        return new $class($params);
    }

    /**
     * Start an export for a user: returns a download response when it is small, else queues it.
     *
     * @param  array<string, mixed>  $params
     */
    public static function start(User $user, string $kind, string $format, array $params, bool $forceQueue = false): Response|Export
    {
        $exporter = self::make($kind, $params);
        abort_unless($exporter->authorize($user), 403);
        $format = in_array($format, $exporter->formats(), true) ? $format : $exporter->formats()[0];
        $export = Export::create([
            'workspace_id' => app(CurrentWorkspace::class)->get()?->id, 'user_id' => $user->id, 'kind' => $kind, 'format' => $format,
            'params' => $params, 'status' => 'queued', 'file_name' => Str::limit($exporter->filename(), 120, '').'.'.$format,
        ]);

        if (! $forceQueue && ! $exporter->alwaysQueued() && $exporter->estimate() <= self::INLINE_LIMIT) {
            self::run($export, notify: false);
            $export->refresh();
            abort_unless($export->status === 'done', 500, $export->error ?? 'export_failed');

            return Storage::disk('local')->download($export->file_path, $export->file_name);
        }

        RunExport::dispatch($export->id);

        return $export;
    }

    /** Builds the file (called inline or by the job, inside the export's workspace). */
    public static function run(Export $export, bool $notify = true): void
    {
        $export->forceFill(['status' => 'running'])->save();
        $dir = 'exports/'.$export->id;
        $path = $dir.'/'.Str::slug(pathinfo((string) $export->file_name, PATHINFO_FILENAME)).'.'.$export->format;
        Storage::disk('local')->makeDirectory($dir);
        $abs = Storage::disk('local')->path($path);

        try {
            $exporter = self::make($export->kind, $export->params ?? []);
            $rows = $exporter->writeCustom($export->format, $abs) ? null : self::writeTable($exporter, $export->format, $abs);
            $export->forceFill([
                'status' => 'done', 'file_path' => $path, 'size' => filesize($abs) ?: 0, 'rows' => $rows,
                'finished_at' => now(), 'expires_at' => now()->addHours(Export::TTL_HOURS),
            ])->save();
            if ($notify) {
                Notify::inBrand($export->workspace_id, $export->user, new AppNotification('export_ready', __('Your export is ready'), __(':file is ready to download for the next 24 hours.', ['file' => $export->file_name]), "/exports/{$export->id}/download"));
            }
        } catch (Throwable $e) {
            report($e);
            $export->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 280), 'finished_at' => now()])->save();
            if ($notify) {
                Notify::inBrand($export->workspace_id, $export->user, new AppNotification('export_ready', __('Export failed'), __(':file could not be created. Please try again.', ['file' => $export->file_name]), '/exports'));
            }
        }
    }

    /** @return int rows written */
    private static function writeTable(Exporter $exporter, string $format, string $abs): int
    {
        $n = 0;
        $safe = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : SpreadsheetSafe::cell($v);

        if ($format === 'xlsx') {
            $writer = new XlsxWriter;
            $writer->openToFile($abs);
            $writer->getCurrentSheet()->setName(mb_substr($exporter->title(), 0, 31));
            $writer->addRow(Row::fromValues($exporter->columns()));
            foreach ($exporter->rows() as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => is_scalar($v) || $v === null ? $v : $safe($v), $row)));
                $n++;
            }
            foreach ($exporter->extraSheets() as $name => $sheet) {
                $writer->addNewSheetAndMakeItCurrent()->setName(mb_substr($name, 0, 31));
                $writer->addRow(Row::fromValues($sheet['columns']));
                foreach ($sheet['rows'] as $row) {
                    $writer->addRow(Row::fromValues($row));
                }
            }
            $writer->close();

            return $n;
        }

        $out = fopen($abs, 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8 (Hindi names) correctly
        fputcsv($out, $exporter->columns(), escape: '');
        foreach ($exporter->rows() as $row) {
            fputcsv($out, array_map($safe, $row), escape: '');
            $n++;
        }
        fclose($out);

        return $n;
    }

    /** Deletes expired files (scheduled hourly). @return int removed */
    public static function prune(): int
    {
        $n = 0;
        Export::where(fn ($q) => $q->where('expires_at', '<', now())->orWhere(fn ($q) => $q->whereNull('expires_at')->where('created_at', '<', now()->subDays(2))))
            ->chunkById(200, function ($rows) use (&$n) {
                foreach ($rows as $e) {
                    Storage::disk('local')->deleteDirectory('exports/'.$e->id);
                    $e->delete();
                    $n++;
                }
            });

        return $n;
    }
}
