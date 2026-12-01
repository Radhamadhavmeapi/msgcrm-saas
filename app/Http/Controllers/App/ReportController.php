<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Reports\Analytics;
use App\Support\Tenancy\CurrentWorkspace;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports & analytics with a date range, CSV export per section and a PDF summary. Owners/admins. */
class ReportController extends Controller
{
    public const SECTIONS = ['daily', 'byNumber', 'bySource', 'campaigns', 'agents', 'flows', 'keywords', 'words', 'growth'];

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $this->authorize('update', $current->get());
        $a = $this->analytics($request, $current);

        return Inertia::render('reports/index', ['range' => ['from' => $a->from->copy()->setTimezone($a->tz)->toDateString(), 'to' => $a->to->copy()->setTimezone($a->tz)->toDateString()], ...$a->all()]);
    }

    public function csv(Request $request, CurrentWorkspace $current, string $section): StreamedResponse
    {
        $this->authorize('update', $current->get());
        abort_unless(in_array($section, self::SECTIONS, true), 404);
        $a = $this->analytics($request, $current);
        $rows = $a->{$section}();
        Audit::log('reports.exported', $current->get(), ['section' => $section, 'format' => 'csv']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8
            if ($rows) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $r) {
                    // Neutralise spreadsheet formulas in user-provided text.
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $r));
                }
            }
            fclose($out);
        }, "report-{$section}-{$a->from->toDateString()}-{$a->to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(Request $request, CurrentWorkspace $current): HttpResponse
    {
        $this->authorize('update', $current->get());
        $a = $this->analytics($request, $current);
        $o = new Options;
        $o->set('isRemoteEnabled', false);
        $o->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($o);
        $pdf->loadHtml(view('reports.pdf', ['ws' => $current->get(), 'a' => $a->all(), 'from' => $a->from, 'to' => $a->to])->render());
        $pdf->setPaper('A4');
        $pdf->render();
        Audit::log('reports.exported', $current->get(), ['format' => 'pdf']);

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="report-'.$a->from->toDateString().'-'.$a->to->toDateString().'.pdf"']);
    }

    private function analytics(Request $request, CurrentWorkspace $current): Analytics
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $tz = $current->get()->timezone ?: 'Asia/Kolkata';
        $to = isset($data['to']) ? now($tz)->parse($data['to'], $tz)->endOfDay() : now($tz)->endOfDay();
        $from = isset($data['from']) ? now($tz)->parse($data['from'], $tz)->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(365)->startOfDay();
        }

        return new Analytics($from->copy()->utc(), $to->copy()->utc(), $tz);
    }
}
