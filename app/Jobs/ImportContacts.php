<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\CustomField;
use App\Models\LifecycleStage;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Contacts\SpreadsheetReader;
use App\Support\Notify;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Imports a mapped CSV/XLSX in the background. Mapping: column index => phone | name | email |
 * company | tags | stage | field:<key> | skip. Options: duplicates (skip | fill | overwrite),
 * tag_ids, opt_in (bool), region. Opt-outs are never undone by an import.
 */
class ImportContacts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $importId) {}

    public function handle(CurrentWorkspace $current): void
    {
        $import = ContactImport::withoutGlobalScopes()->findOrFail($this->importId);
        $workspace = Workspace::findOrFail($import->workspace_id);

        $current->runAs($workspace, fn () => $this->run($import, $workspace));
    }

    private function run(ContactImport $import, Workspace $workspace): void
    {
        $import->forceFill(['status' => 'processing', 'started_at' => now()])->save();
        $map = $import->mapping ?? [];
        $opt = $import->options ?? [];
        $mode = in_array($opt['duplicates'] ?? 'fill', ['skip', 'fill', 'overwrite'], true) ? ($opt['duplicates'] ?? 'fill') : 'fill';
        $region = preg_match('/^[A-Z]{2}$/', (string) ($opt['region'] ?? 'IN')) ? $opt['region'] : 'IN';
        $baseTags = Tag::whereIn('id', (array) ($opt['tag_ids'] ?? []))->pluck('id')->all();
        $fields = CustomField::all()->keyBy('key');
        $stages = LifecycleStage::ordered()->keyBy(fn ($s) => mb_strtolower($s->name));
        $tagCache = Tag::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id])->all();
        $limit = $workspace->planLimits()['max_contacts'] ?? null;
        $room = $limit === null ? PHP_INT_MAX : max(0, $limit - Usage::for($workspace)['contacts']);

        $path = Storage::disk('local')->path($import->file_path);
        $ext = pathinfo($import->original_name, PATHINFO_EXTENSION);
        $import->forceFill(['total' => SpreadsheetReader::preview($path, $ext, 0)['total']])->save();

        $errors = [];
        $seen = [];
        $c = ['processed' => 0, 'created_count' => 0, 'updated_count' => 0, 'skipped_count' => 0, 'failed_count' => 0];

        try {
            foreach (SpreadsheetReader::rows($path, $ext) as $line => $cells) {
                if ($line === 1 || array_filter($cells, fn ($v) => $v !== '') === []) {
                    continue;
                }
                $c['processed']++;
                $row = ['tags' => [], 'fields' => []];
                foreach ($map as $idx => $target) {
                    $v = $cells[(int) $idx] ?? '';
                    if ($v === '' || $target === 'skip') {
                        continue;
                    }
                    if (in_array($target, ['phone', 'name', 'email', 'company', 'stage'], true)) {
                        $row[$target] = $v;
                    } elseif ($target === 'tags') {
                        $row['tags'] = [...$row['tags'], ...preg_split('/[;,|]/', $v)];
                    } elseif (str_starts_with($target, 'field:') && ($f = $fields[substr($target, 6)] ?? null)) {
                        $cast = $f->cast($v);
                        $cast === null ? null : $row['fields'][$f->key] = $cast;
                    }
                }

                $phone = Phone::normalize($row['phone'] ?? null, $region);
                $fail = match (true) {
                    $phone === null => __('Invalid or missing phone number'),
                    isset($seen[$phone]) => __('Duplicate of row :row in this file', ['row' => $seen[$phone]]),
                    isset($row['email']) && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL) => __('Invalid email'),
                    default => null,
                };
                if ($fail) {
                    $c[isset($seen[$phone ?? '']) ? 'skipped_count' : 'failed_count']++;
                    $errors[] = [$line, $row['phone'] ?? '', $fail];
                    $this->progress($import, $c);

                    continue;
                }
                $seen[$phone] = $line;

                $tagIds = $baseTags;
                foreach (array_filter(array_map('trim', $row['tags'])) as $name) {
                    $key = mb_strtolower(mb_substr($name, 0, 50));
                    $tagIds[] = $tagCache[$key] ??= Tag::create(['name' => mb_substr($name, 0, 50), 'color' => '#6366f1'])->id;
                }
                $stageId = isset($row['stage']) ? ($stages[mb_strtolower($row['stage'])]->id ?? null) : null;
                $attrs = array_filter([
                    'name' => isset($row['name']) ? mb_substr($row['name'], 0, 150) : null,
                    'email' => $row['email'] ?? null,
                    'company' => isset($row['company']) ? mb_substr($row['company'], 0, 150) : null,
                    'lifecycle_stage_id' => $stageId,
                ], fn ($v) => $v !== null);

                DB::transaction(function () use ($phone, $attrs, $row, $tagIds, $mode, $opt, &$c, &$room, &$errors, $line) {
                    $contact = Contact::withTrashed()->where('phone', $phone)->first();

                    if ($contact && ! $contact->trashed()) {
                        if ($mode === 'skip') {
                            $c['skipped_count']++;

                            return;
                        }
                        foreach ($attrs as $k => $v) {
                            if ($mode === 'overwrite' || blank($contact->{$k})) {
                                $contact->{$k} = $v;
                            }
                        }
                        $contact->custom_fields = $mode === 'overwrite' ? [...($contact->custom_fields ?? []), ...$row['fields']] : [...$row['fields'], ...($contact->custom_fields ?? [])];
                        $c['updated_count']++;
                    } else {
                        if ($room <= 0) {
                            $c['failed_count']++;
                            $errors[] = [$line, $phone, __('Plan contact limit reached')];

                            return;
                        }
                        $room--;
                        $contact ??= new Contact;
                        $contact->trashed() && $contact->restore();
                        $contact->fill(['phone' => $phone, 'source' => 'import', ...$attrs, 'custom_fields' => $row['fields'] ?: null]);
                        $c['created_count']++;
                    }

                    if (! empty($opt['opt_in']) && ! $contact->opted_out_at && ! $contact->opted_in_at) {
                        $contact->opted_in_at = now();
                        $contact->opt_in_source = 'import';
                    }
                    $contact->save();

                    if ($tagIds) {
                        DB::table('contact_tag')->insertOrIgnore(array_map(fn ($t) => ['contact_id' => $contact->id, 'tag_id' => $t], array_unique($tagIds)));
                    }
                });
                $this->progress($import, $c);
            }

            $import->forceFill([...$c, 'status' => 'done', 'finished_at' => now(), 'error_file_path' => $this->writeErrors($import, $errors)])->save();
            Audit::log('contact.imported', $import, ['created' => $c['created_count'], 'updated' => $c['updated_count'], 'failed' => $c['failed_count']], actor: $import->user_id ? User::find($import->user_id) : null, workspaceId: $workspace->id);
            $this->notifyDone($workspace, $import, true);
        } catch (Throwable $e) {
            report($e);
            $import->forceFill([...$c, 'status' => 'failed', 'finished_at' => now(), 'message' => mb_substr(__('The file could not be read. Check it is a valid CSV or XLSX.'), 0, 255), 'error_file_path' => $this->writeErrors($import, $errors)])->save();
            $this->notifyDone($workspace, $import, false);
        }
    }

    /** Tell whoever started the import (in-app, plus email/WhatsApp per their settings). */
    private function notifyDone($workspace, $import, bool $ok): void
    {
        $user = $import->user_id ? User::find($import->user_id) : null;
        if (! $user) {
            return;
        }
        Notify::managers($workspace, 'import_finished', fn () => $ok
            ? [__('Import finished: :file', ['file' => $import->original_name]), __(':created added, :updated updated, :failed failed.', ['created' => $import->created_count, 'updated' => $import->updated_count, 'failed' => $import->failed_count])]
            : [__('Import failed: :file', ['file' => $import->original_name]), __('The file could not be read. Check it is a valid CSV or XLSX.')], '/contacts/import', $user);
    }

    /** @param array<string, int> $c */
    private function progress(ContactImport $import, array $c): void
    {
        if ($c['processed'] % 200 === 0) {
            $import->forceFill($c)->save();
        }
    }

    /** @param list<array{0:int,1:string,2:string}> $errors */
    private function writeErrors(ContactImport $import, array $errors): ?string
    {
        if ($errors === []) {
            return null;
        }

        $path = 'imports/'.$import->workspace_id.'/errors-'.$import->id.'.csv';
        $fh = fopen('php://temp', 'w+');
        fputcsv($fh, ['row', 'phone', 'error'], escape: '');
        foreach ($errors as $e) {
            fputcsv($fh, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $e), escape: '');
        }
        rewind($fh);
        Storage::disk('local')->put($path, stream_get_contents($fh));

        return $path;
    }
}
