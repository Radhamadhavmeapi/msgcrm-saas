<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Numbers\NumberSafety;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The owner's sending-safety choices: for the whole workspace (Settings → WhatsApp) and per
 * number (number page). Values equal to the recommendation are not stored, so they keep following
 * the admin's recommendation. Riskier values need the "I understand the risk" tick; every change is
 * audit-logged (and shown to the admin on the workspace page).
 */
class SendingSafetyController extends Controller
{
    /** Recommended values for the workspace form; the daily limit is the strictest of its numbers' warm-up today. */
    public static function recommendedFor(Workspace $ws): array
    {
        $rec = NumberSafety::recommended();
        $limits = WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->whereNotNull('first_linked_at')->get()->map(fn (WaNumber $n) => NumberSafety::recommendedLimit($n));
        $rec['daily_limit'] = $limits->min() ?? $rec['daily_limit'];

        return $rec;
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('update', $ws);
        $before = NumberSafety::workspaceOverrides($ws);
        [$values, $risk] = $this->validated($request, self::recommendedFor($ws), NumberSafety::recommended());

        $ws->forceFill(['crm_settings' => [...($ws->crm_settings ?? []), 'sending_safety' => $values]])->save();
        Audit::log('workspace.sending_safety_updated', $ws, ['before' => $before, 'after' => $values, 'risk' => $risk['level'], 'risky' => $risk['fields']], workspaceId: $ws->id);
        $this->toast(__('Sending safety saved.'));

        return back();
    }

    public function updateNumber(Request $request, CurrentWorkspace $current, int $number): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = WaNumber::findOrFail($number);
        $before = NumberSafety::numberOverrides($row);
        if ($request->boolean('reset')) {
            $row->forceFill(['safety_settings' => null])->save();
            Audit::log('number.sending_safety_updated', $row, ['before' => $before, 'after' => [], 'risk' => 'ok', 'risky' => []]);
            $this->toast(__('This number uses the workspace settings again.'));

            return back();
        }
        $rec = NumberSafety::recommended($row);
        // Compare with what the workspace already uses, and the risk against the recommendation.
        $base = [...$rec, ...NumberSafety::workspaceOverrides($current->get())];
        [$values, $risk] = $this->validated($request, $rec, $base);

        $row->forceFill(['safety_settings' => $values ?: null])->save();
        Audit::log('number.sending_safety_updated', $row, ['before' => $before, 'after' => $values, 'risk' => $risk['level'], 'risky' => $risk['fields']]);
        $this->toast(__('Sending safety for this number saved.'));

        return back();
    }

    /**
     * @param  array<string, mixed>  $rec  recommendation the risk is measured against
     * @param  array<string, mixed>  $base  values that need not be stored (unchanged)
     * @return array{0: array<string, mixed>, 1: array{level: string, fields: list<string>}}
     */
    private function validated(Request $request, array $rec, array $base): array
    {
        $data = $request->validate([
            'daily_limit' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'gap_min' => ['required', 'integer', 'min:1', 'max:600'],
            'gap_max' => ['required', 'integer', 'gte:gap_min', 'max:900'],
            'batch_size' => ['required', 'integer', 'min:0', 'max:1000'],
            'break_min' => ['required', 'integer', 'min:0', 'max:240'],
            'break_max' => ['required', 'integer', 'gte:break_min', 'max:240'],
            'window_start' => ['required', 'date_format:H:i'],
            'window_end' => ['required', 'date_format:H:i'],
            'auto_pause' => ['required', 'boolean'],
            'risk_ack' => ['boolean'],
        ]);
        $values = collect(NumberSafety::FIELDS)->mapWithKeys(fn ($k) => [$k => $k === 'auto_pause' ? (bool) $data[$k] : ($data[$k] ?? null)])->all();
        $risk = NumberSafety::risk($values, $rec);
        if ($risk['level'] !== 'ok' && ! $request->boolean('risk_ack')) {
            throw ValidationException::withMessages(['risk_ack' => __('Tick "I understand the risk" to save settings riskier than recommended.')]);
        }
        // Keep only what differs from what applies anyway; the rest follows the recommendation.
        // A daily limit is kept whenever the customer turns one on (even at the recommended value): no limit is the default.
        $values = array_filter($values, fn ($v, $k) => $v !== null && $v !== '' && ($k === 'daily_limit' || (string) (is_bool($v) ? (int) $v : $v) !== (string) (is_bool($base[$k] ?? null) ? (int) $base[$k] : ($base[$k] ?? ''))), ARRAY_FILTER_USE_BOTH);

        return [$values, $risk];
    }
}
