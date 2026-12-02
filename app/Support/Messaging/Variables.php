<?php

namespace App\Support\Messaging;

use App\Models\ChatForm;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The one list of message variables ({{first_name}}, {{business_name}}, …) shown in every message
 * box and filled by TemplateRenderer. Values are lazy closures: a value is only worked out (and only
 * queried) when the text actually uses it, so bulk sends stay cheap.
 *
 * Context (all optional): number (WaNumber), deal (Deal), campaign (['coupon_code', 'offer_end_date']).
 */
class Variables
{
    public const BUSINESS_FIELDS = ['name', 'whatsapp', 'website', 'support_email', 'address', 'payment_link'];

    /** Keys only some message boxes fill (group welcome, forms, flows): known, but not in the catalog. */
    public const CONTEXT_KEYS = ['group', 'count', 'members', 'member', 'message'];

    /**
     * Catalog for the UI: groups of [key, label, description, example].
     *
     * @return list<array{key: string, label: string, items: list<array{key: string, label: string, description: string, example: string}>}>
     */
    public static function catalog(?Workspace $ws = null): array
    {
        $ws ??= self::workspace();
        $b = self::business($ws);
        $tz = $ws?->timezone ?: 'Asia/Kolkata';
        $now = CarbonImmutable::now($tz);
        $i = fn (string $key, string $label, string $description, string $example) => compact('key', 'label', 'description', 'example');

        $custom = $ws ? CustomField::withoutGlobalScopes()->where('workspace_id', $ws->id)->orderBy('sort')->get(['key', 'label', 'type']) : collect();

        return [
            ['key' => 'contact', 'label' => __('Contact'), 'items' => [
                $i('first_name', __('First name'), __('First word of the contact\'s name.'), 'Priya'),
                $i('last_name', __('Last name'), __('Last word of the contact\'s name (empty for one-word names).'), 'Sharma'),
                $i('name', __('Full name'), __('The contact\'s full name.'), 'Priya Sharma'),
                $i('phone', __('Phone'), __('WhatsApp number with country code.'), '+919876543210'),
                $i('email', __('Email'), __('Email address saved on the contact.'), 'priya@example.com'),
                $i('company', __('Company'), __('Company saved on the contact.'), 'Sharma Traders'),
                $i('city', __('City'), __('From the contact\'s "city" custom field.'), 'Pune'),
                $i('stage', __('Stage'), __('Lifecycle stage, e.g. Lead or Customer.'), 'Customer'),
                $i('tags', __('Tags'), __('All tags, separated by commas.'), 'VIP, Wholesale'),
                $i('owner_name', __('Owner name'), __('Team member who owns the contact.'), 'Rahul'),
                ...$custom->map(fn ($f) => $i('custom.'.$f->key, $f->label, __('Custom field (:type).', ['type' => $f->type]), match ($f->type) {
                    'date' => $now->format('d M Y'), 'number' => '42', 'checkbox' => __('Yes'), default => $f->label,
                }))->all(),
            ]],
            ['key' => 'business', 'label' => __('Business'), 'items' => [
                $i('business_name', __('Business name'), __('From Settings → Business details.'), $b['name'] ?: 'Radha Sweets'),
                $i('business_whatsapp', __('WhatsApp number'), __('The number sending the message (or the one in Business details).'), $b['whatsapp'] ?: '+919152346237'),
                $i('business_website', __('Website'), __('From Settings → Business details.'), $b['website'] ?: 'https://example.com'),
                $i('support_email', __('Support email'), __('From Settings → Business details.'), $b['support_email'] ?: 'help@example.com'),
                $i('business_address', __('Address'), __('From Settings → Business details.'), $b['address'] ?: 'MG Road, Pune'),
            ]],
            ['key' => 'datetime', 'label' => __('Date & time'), 'items' => [
                $i('today', __('Today'), __('Today\'s date in your workspace time zone.'), $now->format('d M Y')),
                $i('tomorrow', __('Tomorrow'), __('Tomorrow\'s date.'), $now->addDay()->format('d M Y')),
                $i('day_name', __('Day name'), __('Today\'s weekday.'), $now->translatedFormat('l')),
                $i('time', __('Time'), __('Current time, e.g. 4:30 PM.'), $now->format('g:i A')),
                $i('greeting', __('Greeting'), __('Good morning / afternoon / evening, by the time of day.'), self::greeting($now)),
            ]],
            ['key' => 'deals', 'label' => __('Deals & billing'), 'items' => [
                $i('deal_title', __('Deal title'), __('The deal being worked on, or the contact\'s latest open deal.'), __('Wedding order')),
                $i('deal_value', __('Deal value'), __('Deal value with currency, e.g. ₹12,500.'), '₹12,500'),
                $i('deal_due_date', __('Deal due date'), __('Expected close date of the deal.'), $now->addDays(7)->format('d M Y')),
                $i('invoice_amount', __('Invoice amount'), __('Total of the deal\'s line items (or its value).'), '₹12,500'),
                $i('payment_link', __('Payment link'), __('From Settings → Business details (e.g. your UPI or Razorpay link).'), $b['payment_link'] ?: 'https://rzp.io/l/example'),
            ]],
            ['key' => 'campaign', 'label' => __('Campaign'), 'items' => [
                $i('coupon_code', __('Coupon code'), __('Set on each campaign (empty elsewhere: use a fallback).'), 'DIWALI20'),
                $i('offer_end_date', __('Offer end date'), __('Set on each campaign.'), $now->addDays(5)->format('d M Y')),
            ]],
            ['key' => 'links', 'label' => __('Links'), 'items' => [
                $i('click_to_chat_link', __('Click-to-chat link'), __('wa.me link that opens a chat with your number.'), 'https://wa.me/919152346237'),
                $i('form_link', __('Form link'), __('Link to your newest active form.'), url('/f/example')),
                $i('opt_out_text', __('Opt-out text'), __('How to unsubscribe, e.g. "Reply STOP to unsubscribe".'), self::optOutText()),
            ]],
        ];
    }

    /** Every key a message may use. @return list<string> */
    public static function keys(?Workspace $ws = null): array
    {
        $keys = [];
        foreach (self::catalog($ws) as $group) {
            foreach ($group['items'] as $item) {
                $keys[] = $item['key'];
            }
        }

        // Older names that keep working.
        return [...$keys, 'full_name', 'date', ...self::CONTEXT_KEYS];
    }

    /** Variables used in the text that nobody fills. @return list<string> */
    public static function unknown(?string $text, ?Workspace $ws = null, array $extraKeys = []): array
    {
        $known = [...self::keys($ws), ...$extraKeys];

        return array_values(array_filter(TemplateRenderer::used($text), fn ($k) => ! in_array($k, $known, true) && ! str_starts_with($k, 'flow.')));
    }

    /**
     * Lazy values for one contact. @return array<string, string|Closure(): string>
     */
    public static function values(?Contact $contact, ?Workspace $ws = null, array $context = []): array
    {
        if (! $ws) {
            // The current workspace when it is the contact's (campaigns, jobs run inside runAs), so a
            // bulk send doesn't look the workspace up again for every message.
            $current = self::workspace();
            $ws = $contact?->workspace_id && $current?->id !== $contact->workspace_id ? Workspace::find($contact->workspace_id) : $current;
        }
        $tz = $ws?->timezone ?: 'Asia/Kolkata';
        $now = CarbonImmutable::now($tz);
        $name = trim((string) $contact?->name);
        $parts = $name !== '' ? preg_split('/\s+/u', $name) : [];
        $business = fn () => self::business($ws);
        /** @var WaNumber|null $number */
        $number = $context['number'] ?? null;
        $dealCache = false; // looked up once per message, only if a deal variable is used
        $deal = function () use ($context, $contact, &$dealCache): ?Deal {
            if (($context['deal'] ?? null) instanceof Deal) {
                return $context['deal'];
            }
            if ($dealCache === false) {
                $dealCache = $contact ? Deal::withoutGlobalScopes()->where('contact_id', $contact->id)->where('status', 'open')->latest('id')->first() : null;
            }

            return $dealCache;
        };
        $currency = fn () => ['INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£'][strtoupper((string) (($ws?->crm_settings ?? [])['currency'] ?? 'INR'))] ?? '';
        $money = fn ($v) => $v === null ? '' : $currency().number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2);
        $waNumber = function () use ($number, $business, $ws): string {
            if ($number?->phone) {
                return '+'.ltrim((string) $number->phone, '+');
            }
            if ($business()['whatsapp']) {
                return $business()['whatsapp'];
            }
            $n = $ws ? WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->whereNotNull('phone')->orderByRaw("status = 'connected' desc")->orderBy('id')->value('phone') : null;

            return $n ? '+'.ltrim((string) $n, '+') : '';
        };

        $vars = [
            'name' => $name,
            'full_name' => $name,
            'first_name' => $parts[0] ?? '',
            'last_name' => count($parts) > 1 ? end($parts) : '',
            'phone' => $contact ? '+'.ltrim((string) $contact->phone, '+') : '',
            'email' => (string) $contact?->email,
            'company' => (string) $contact?->company,
            'city' => (string) (((array) ($contact?->custom_fields ?? []))['city'] ?? ''),
            'stage' => fn () => (string) $contact?->stage()->withoutGlobalScopes()->value('name'),
            'tags' => fn () => $contact ? $contact->tags()->withoutGlobalScopes()->orderBy('name')->pluck('name')->implode(', ') : '',
            'owner_name' => fn () => (string) $contact?->owner()->value('name'),
            'business_name' => fn () => $business()['name'] ?: (string) $ws?->name,
            'business_whatsapp' => $waNumber,
            'business_website' => fn () => $business()['website'],
            'support_email' => fn () => $business()['support_email'],
            'business_address' => fn () => $business()['address'],
            'payment_link' => fn () => $business()['payment_link'],
            'date' => $now->format('d M Y'),
            'today' => $now->format('d M Y'),
            'tomorrow' => $now->addDay()->format('d M Y'),
            'day_name' => $now->translatedFormat('l'),
            'time' => $now->format('g:i A'),
            'greeting' => fn () => self::greeting($now),
            'deal_title' => fn () => (string) $deal()?->title,
            'deal_value' => fn () => ($d = $deal()) ? $money($d->value) : '',
            'deal_due_date' => fn () => $deal()?->expected_close_on?->format('d M Y') ?? '',
            'invoice_amount' => function () use ($deal, $money) {
                $d = $deal();
                if (! $d) {
                    return '';
                }
                $sum = $d->items()->get()->sum(fn ($i) => $i->quantity * $i->unit_price * (1 - $i->discount_pct / 100) * (1 + $i->tax_rate / 100));

                return $money($sum > 0 ? $sum : $d->value);
            },
            'coupon_code' => (string) ($context['campaign']['coupon_code'] ?? ''),
            'offer_end_date' => ($e = $context['campaign']['offer_end_date'] ?? null) ? CarbonImmutable::parse($e)->format('d M Y') : '',
            'click_to_chat_link' => fn () => ($p = preg_replace('/\D/', '', $waNumber())) ? 'https://wa.me/'.$p : '',
            'form_link' => fn () => ($slug = $ws ? ChatForm::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('is_active', true)->latest('id')->value('slug') : null) ? url('/f/'.$slug) : '',
            'opt_out_text' => fn () => self::optOutText(),
        ];

        foreach ((array) ($contact?->custom_fields ?? []) as $k => $v) {
            $vars['custom.'.$k] = is_bool($v) ? ($v ? __('Yes') : __('No')) : (is_scalar($v) ? (string) $v : implode(', ', (array) $v));
        }

        return $vars;
    }

    /** @return array{name: string, whatsapp: string, website: string, support_email: string, address: string, payment_link: string} */
    public static function business(?Workspace $ws): array
    {
        $b = (array) ($ws?->business ?? []);

        return array_combine(self::BUSINESS_FIELDS, array_map(fn ($k) => trim((string) ($b[$k] ?? '')), self::BUSINESS_FIELDS));
    }

    public static function greeting(CarbonImmutable $at): string
    {
        $h = (int) $at->format('G');

        return match (true) {
            $h >= 5 && $h < 12 => __('Good morning'),
            $h >= 12 && $h < 17 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    public static function optOutText(): string
    {
        $raw = Settings::get('whatsapp.opt_out_keywords', ['STOP', 'UNSUBSCRIBE']);
        $kw = array_values(array_filter(array_map('trim', is_array($raw) ? $raw : explode(',', (string) $raw))));

        return __('Reply :word to unsubscribe', ['word' => mb_strtoupper($kw[0] ?? 'STOP')]);
    }

    private static function workspace(): ?Workspace
    {
        return app(CurrentWorkspace::class)->get();
    }
}
