<?php
use App\Models\{Campaign, CampaignRecipient, Message};
$c = Campaign::withoutGlobalScopes()->find(1);
app(App\Support\Tenancy\CurrentWorkspace::class)->runAs(App\Models\Workspace::find($c->workspace_id), function () use ($c) {
    foreach (CampaignRecipient::where('campaign_id', $c->id)->whereNotNull('sent_at')->whereNull('message_id')->get() as $i => $r) {
        $m = Message::create(['wa_number_id' => $r->wa_number_id, 'contact_id' => $r->contact_id, 'campaign_id' => $c->id, 'direction' => 'out', 'type' => 'text', 'body' => 'Diwali hamper offer',
            'wa_message_id' => 'DEV1-'.$r->id, 'remote_phone' => $r->phone, 'status' => $r->read_at ? 'read' : ($r->delivered_at ? 'delivered' : 'sent'), 'source' => 'campaign',
            'sent_at' => $r->sent_at, 'delivered_at' => $r->delivered_at, 'read_at' => $r->read_at, 'created_at' => $r->sent_at, 'updated_at' => $r->sent_at]);
        $r->forceFill(['message_id' => $m->id])->save();
    }
    echo json_encode($c->recount()->only(Campaign::COUNTERS)), "\n";
});
