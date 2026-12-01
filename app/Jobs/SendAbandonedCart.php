<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Integration;
use App\Models\MessageTemplate;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Automation\Automation;
use App\Support\Messaging\OutboundPayload;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** Abandoned-cart reminder after the configured delay, unless the customer ordered meanwhile. */
class SendAbandonedCart implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $integrationId, public string $phone, public array $vars) {}

    public function handle(CurrentWorkspace $current, Automation $automation): void
    {
        $i = Integration::withoutGlobalScopes()->with('workspace')->find($this->integrationId);

        if (! $i || ! $i->is_active || Cache::pull('cart-ordered:'.$i->id.':'.$this->phone) || ! ($rule = $i->rule('abandoned_cart'))) {
            return;
        }

        $current->runAs(Workspace::findOrFail($i->workspace_id), function () use ($i, $rule, $automation) {
            $number = $i->wa_number_id ? WaNumber::find($i->wa_number_id) : WaNumber::where('status', 'connected')->orderBy('id')->first();
            $tpl = ! empty($rule['template_id']) ? MessageTemplate::with('media')->find($rule['template_id']) : null;
            $contact = Contact::where('phone', $this->phone)->first();

            if ($number) {
                $payload = $tpl ? OutboundPayload::fromTemplate($tpl, $contact, $this->vars) : ['type' => 'text', 'text' => TemplateRenderer::render((string) ($rule['text'] ?? ''), TemplateRenderer::variables($contact, $this->vars))];
                if ($payload['type'] === 'text' && blank($payload['text'])) {
                    return;
                }
                $automation->reply($number, $this->phone, $payload, 'integration');
            }
        });
    }
}
