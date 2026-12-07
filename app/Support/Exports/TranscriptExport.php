<?php

namespace App\Support\Exports;

use App\Models\Conversation;
use App\Support\Billing\InvoicePdf;
use App\Support\Branding\Brand;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Time;
use Dompdf\Dompdf;
use Dompdf\Options;

/** One Live Chat conversation as PDF or plain text. Params: conversation_id. */
class TranscriptExport extends Exporter
{
    private ?Conversation $c = null;

    private function conversation(): Conversation
    {
        return $this->c ??= Conversation::with(['contact', 'number'])->findOrFail((int) ($this->params['conversation_id'] ?? 0));
    }

    public function formats(): array
    {
        return ['pdf', 'txt'];
    }

    public function title(): string
    {
        return 'Transcript';
    }

    public function filename(): string
    {
        $c = $this->conversation();

        return 'chat-'.($c->contact?->name ?: $c->name ?: $c->phone).'-'.now()->format('Y-m-d');
    }

    public function estimate(): int
    {
        return $this->conversation()->messages()->count();
    }

    public function columns(): array
    {
        return ['time', 'from', 'type', 'text', 'direction'];
    }

    /** @return iterable<int, array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    public function rows(): iterable
    {
        $c = $this->conversation();
        $tz = app(CurrentWorkspace::class)->get()?->timezone ?? 'Asia/Kolkata';
        $them = $c->contact?->name ?: $c->name ?: '+'.$c->phone;
        foreach ($c->messages()->with(['sender:id,name', 'media'])->orderBy('id')->lazyById(1000) as $m) {
            $who = $m->direction === 'in' ? $them : ($m->sent_by ? ($m->sender?->name ?? __('Team')) : ($m->source === 'flow' || $m->source === 'ai' ? __('Bot') : __('Team')));
            $text = (string) ($m->body ?? '');
            if ($m->type !== 'text') {
                $text = '['.$m->type.($m->media?->name ? ': '.$m->media->name : '').']'.($text !== '' ? ' '.$text : '');
            }
            yield [Time::full($m->sent_at ?? $m->created_at, $tz) ?? '', $who, (string) $m->type, $text, (string) $m->direction];
        }
    }

    public function writeCustom(string $format, string $path): bool
    {
        $c = $this->conversation();
        $rows = iterator_to_array($this->rows(), false);
        $brand = app(Brand::class);
        $title = __('Chat with :name', ['name' => $c->contact?->name ?: $c->name ?: '+'.$c->phone]);

        if ($format === 'txt') {
            $lines = [$title, '+'.$c->phone.' · '.__('Number').': '.($c->number?->name ?: '+'.$c->number?->phone), str_repeat('-', 60)];
            foreach ($rows as [$time, $who, , $text]) {
                $lines[] = "[{$time}] {$who}: {$text}";
            }
            file_put_contents($path, implode("\n", $lines)."\n");

            return true;
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('exports.transcript', ['title' => $title, 'c' => $c, 'rows' => $rows, 'appName' => $brand->appName, 'logo' => $brand->isPlatform() ? InvoicePdf::platformLogo() : null])->render());
        $pdf->setPaper('A4');
        $pdf->render();
        file_put_contents($path, (string) $pdf->output());

        return true;
    }
}
