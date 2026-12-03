<?php

namespace App\Jobs;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeSource;
use App\Models\Workspace;
use App\Support\Ai\Ai;
use App\Support\Flows\SafeHttp;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/** Extracts text (PDF, DOCX, TXT, web page), chunks it, and embeds it when the provider supports it. */
class IngestKnowledge implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public const MAX_CHARS = 400000;

    public function __construct(public int $sourceId) {}

    public function handle(CurrentWorkspace $current, Ai $ai): void
    {
        $src = KnowledgeSource::withoutGlobalScopes()->findOrFail($this->sourceId);
        $ws = Workspace::findOrFail($src->workspace_id);

        $current->runAs($ws, function () use ($src, $ws, $ai) {
            try {
                $text = $this->extract($src);
                $text = trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text))));

                if (mb_strlen($text) < 20) {
                    throw new \RuntimeException(__('No readable text was found.'));
                }

                $text = mb_substr($text, 0, self::MAX_CHARS);
                $chunks = self::chunk($text);
                $vectors = $ai->embed($ws, $chunks);

                KnowledgeChunk::where('knowledge_source_id', $src->id)->delete();
                foreach ($chunks as $i => $c) {
                    KnowledgeChunk::create(['knowledge_source_id' => $src->id, 'content' => $c, 'embedding' => isset($vectors[$i]) ? json_encode($vectors[$i]) : null]);
                }

                $src->forceFill(['status' => 'ready', 'error' => null, 'chunks' => count($chunks), 'characters' => mb_strlen($text)])->save();
            } catch (Throwable $e) {
                $src->forceFill(['status' => 'failed', 'error' => mb_substr($e instanceof \RuntimeException ? $e->getMessage() : __('Could not read this source.'), 0, 255)])->save();
            }
        });
    }

    private function extract(KnowledgeSource $src): string
    {
        if ($src->type === 'url') {
            if (! SafeHttp::allowed((string) $src->location)) {
                throw new \RuntimeException(__('Only public web addresses can be added.'));
            }
            try {
                $res = SafeHttp::fetch((string) $src->location, 5 * 1024 * 1024, 15, 'Knowledge-Fetcher/1.0');
            } catch (\RuntimeException $e) {
                throw new \RuntimeException($e->getMessage() === 'too_large' ? __('The page is too large (over 5 MB).') : __('Only public web addresses can be added.'));
            }
            if ($res['status'] !== 200) {
                throw new \RuntimeException(__('The page could not be loaded (:code).', ['code' => $res['status']]));
            }
            $html = preg_replace('#<(script|style|noscript|svg|nav|footer)[^>]*>.*?</\1>#is', ' ', mb_substr($res['body'], 0, 2_000_000));

            return html_entity_decode(strip_tags(preg_replace('#<(br|p|div|li|h[1-6]|tr)[^>]*>#i', "\n", $html)), ENT_QUOTES | ENT_HTML5);
        }

        $path = Storage::disk('local')->path((string) $src->location);

        return match ($src->type === 'text' ? 'txt' : strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => (new Parser)->parseFile($path)->getText(),
            'docx' => self::docx($path),
            default => (string) file_get_contents($path),
        };
    }

    private static function docx(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException(__('This Word file could not be opened.'));
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return html_entity_decode(strip_tags(str_replace(['</w:p>', '<w:tab/>'], ["\n", ' '], $xml)));
    }

    /** ~900-character passages on paragraph/sentence boundaries with a little overlap. @return list<string> */
    public static function chunk(string $text, int $size = 900): array
    {
        $parts = preg_split('/(?<=[.!?।])\s+|\n+/u', $text) ?: [];
        $chunks = [];
        $cur = '';

        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            if (mb_strlen($cur) + mb_strlen($p) > $size && $cur !== '') {
                $chunks[] = $cur;
                $cur = mb_substr($cur, -150).' ';
            }
            $cur .= $p.' ';
            while (mb_strlen($cur) > $size * 1.5) {
                $chunks[] = mb_substr($cur, 0, $size);
                $cur = mb_substr($cur, $size - 150);
            }
        }
        if (trim($cur) !== '') {
            $chunks[] = trim($cur);
        }

        return array_slice(array_map('trim', $chunks), 0, 2000);
    }
}
