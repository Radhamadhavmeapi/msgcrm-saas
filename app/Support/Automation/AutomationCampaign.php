<?php

namespace App\Support\Automation;

use App\Models\Campaign;
use App\Models\WaNumber;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\CampaignLifecycle;

/** Scheduled / recurring / date-greeting sends run as small campaigns (same safe pipeline). */
class AutomationCampaign
{
    /** @param array<string, mixed> $audience */
    public static function launch(string $name, ?int $numberId, ?int $templateId, ?string $text, array $audience, ?int $createdBy = null): ?Campaign
    {
        $number = ($numberId ? WaNumber::find($numberId) : null) ?? WaNumber::where('status', 'connected')->orderBy('id')->first();

        if (! $number || (! $templateId && blank($text))) {
            return null;
        }

        $c = Campaign::create([
            'name' => mb_substr($name, 0, 150),
            'kind' => 'auto',
            'status' => 'draft',
            'template_id' => $templateId,
            'content' => $templateId ? null : ['text' => (string) $text],
            'number_ids' => [$number->id],
            'settings' => ['min_delay' => 8, 'max_delay' => 20, 'batch_size' => 50, 'batch_pause' => 3],
            'audience' => $audience,
            'created_by' => $createdBy,
        ]);

        $result = app(AudienceBuilder::class)->build($c, $audience);

        if ($result['total'] - $result['skipped'] <= 0) {
            $c->forceFill(['status' => 'completed', 'completed_at' => now()])->save();

            return $c;
        }

        app(CampaignLifecycle::class)->start($c);

        return $c;
    }
}
