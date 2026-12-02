<?php

use App\Models\Campaign;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill: copy message receipts (number, sent/delivered/read times, status) onto campaign
 * recipients that missed them, then recount every campaign from its rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('campaign_recipients as r')->join('messages as m', 'm.id', '=', 'r.message_id')
            ->select('r.id', 'r.status', 'r.wa_number_id', 'r.sent_at', 'r.delivered_at', 'r.read_at', 'm.wa_number_id as m_number', 'm.sent_at as m_sent', 'm.created_at as m_created', 'm.delivered_at as m_delivered', 'm.read_at as m_read', 'm.status as m_status')
            ->orderBy('r.id')->chunk(500, function ($rows) {
                $rank = ['pending' => 0, 'sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
                foreach ($rows as $r) {
                    $status = $r->status;
                    if (isset($rank[$status], $rank[$r->m_status]) && $rank[$r->m_status] > $rank[$status]) {
                        $status = $r->m_status;
                    }
                    $new = [
                        'wa_number_id' => $r->wa_number_id ?? $r->m_number,
                        'sent_at' => $r->sent_at ?? $r->m_sent ?? $r->m_created,
                        'delivered_at' => $r->delivered_at ?? $r->m_delivered,
                        'read_at' => $r->read_at ?? $r->m_read,
                        'status' => $status,
                    ];
                    if ($new != ['wa_number_id' => $r->wa_number_id, 'sent_at' => $r->sent_at, 'delivered_at' => $r->delivered_at, 'read_at' => $r->read_at, 'status' => $r->status]) {
                        DB::table('campaign_recipients')->where('id', $r->id)->update($new);
                    }
                }
            });

        Campaign::withoutGlobalScopes()->withTrashed()->orderBy('id')->each(fn (Campaign $c) => $c->recount());
    }

    public function down(): void
    {
        // Data backfill only.
    }
};
