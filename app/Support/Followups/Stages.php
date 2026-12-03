<?php

namespace App\Support\Followups;

use App\Support\Settings\Settings;

/**
 * Follow-up stages (chips) and their message templates. Stages are computed by Followups::sync(); a person can
 * be in several. Copy rule: WhatsApp chat, guides, demo links and videos only.
 */
class Stages
{
    /** @return array<string, array{label: string, tone: string, hint: string}> in funnel order */
    public static function all(): array
    {
        return [
            'lead_new' => ['label' => 'Lead, not signed up', 'tone' => 'info', 'hint' => 'Qualified website lead with no matching account'],
            'email_unverified' => ['label' => 'E-mail not verified', 'tone' => 'warning', 'hint' => 'Account exists, e-mail not verified yet'],
            'never_logged_in' => ['label' => 'Never logged in', 'tone' => 'warning', 'hint' => 'No login since signing up (over a day ago)'],
            'wa_not_connected' => ['label' => 'WhatsApp not connected', 'tone' => 'warning', 'hint' => 'No number connected yet'],
            'connected_no_plan' => ['label' => 'Connected, no plan', 'tone' => 'info', 'hint' => 'Number connected but no paid plan'],
            'trial_active' => ['label' => 'Trial active', 'tone' => 'success', 'hint' => 'Inside the free trial'],
            'trial_ended' => ['label' => 'Trial ended, no plan', 'tone' => 'danger', 'hint' => 'Trial finished without paying'],
            'payment_pending' => ['label' => 'Payment pending / failed', 'tone' => 'danger', 'hint' => 'A payment awaits approval or failed'],
            'renewal_due' => ['label' => 'Renewal due in 7 days', 'tone' => 'warning', 'hint' => 'Paying customer, renewal coming up'],
            'expired' => ['label' => 'Expired / cancelled', 'tone' => 'danger', 'hint' => 'Paid before, plan ended'],
            'had_demo' => ['label' => 'Had a demo', 'tone' => 'muted', 'hint' => 'Set by hand, or a demo-request lead who signed up'],
        ];
    }

    /** Stages that have a message template. */
    public const TEMPLATED = ['lead_new', 'email_unverified', 'never_logged_in', 'wa_not_connected', 'connected_no_plan', 'trial_active', 'trial_ended', 'payment_pending', 'renewal_due', 'expired'];

    public const VARS = ['name', 'business', 'trial_days_left', 'renewal_date', 'signup_link', 'login_link', 'pricing_link', 'payment_link', 'renew_link', 'guide_link', 'coupon_line'];

    /** @return array<string, array{enabled: bool, whatsapp: string, subject: string, email: string, guide: ?string}> */
    public static function defaults(): array
    {
        $sign = "\n\nTeam MsgCRM";

        return [
            'lead_new' => ['enabled' => true, 'guide' => null,
                'whatsapp' => "Hi {{name}} 👋 Thanks for your interest in MsgCRM for {{business}}. You can start your free trial today: {{signup_link}}\nAny question? Just reply here.",
                'subject' => 'Your MsgCRM free trial is ready, {{name}}',
                'email' => "Hi {{name}},\n\nThanks for your interest in MsgCRM for {{business}}. You can start your free trial today and send your first WhatsApp campaign in minutes:\n{{signup_link}}\n\nQuestions? Just reply to this e-mail.".$sign],
            'email_unverified' => ['enabled' => true, 'guide' => '/docs/verify-email',
                'whatsapp' => 'Hi {{name}}, your MsgCRM account is almost ready. Please confirm your e-mail: open the message we sent you, or log in and tap “Resend”. Help: {{guide_link}}',
                'subject' => 'Confirm your e-mail to start using MsgCRM',
                'email' => "Hi {{name}},\n\nYour MsgCRM account is almost ready. Please confirm your e-mail address: open the message we sent you (check Spam or Promotions too), or log in and tap “Resend”:\n{{login_link}}\n\nStep-by-step help: {{guide_link}}".$sign],
            'never_logged_in' => ['enabled' => true, 'guide' => '/docs/dashboard-tour',
                'whatsapp' => 'Hi {{name}}, your MsgCRM account for {{business}} is ready. Log in to get started: {{login_link}}',
                'subject' => 'Your MsgCRM account is ready',
                'email' => "Hi {{name}},\n\nYour MsgCRM account for {{business}} is ready and waiting. Log in to get started:\n{{login_link}}\n\nA 2-minute tour of the dashboard: {{guide_link}}".$sign],
            'wa_not_connected' => ['enabled' => true, 'guide' => '/docs/connect-qr',
                'whatsapp' => 'Hi {{name}}, connecting your WhatsApp to MsgCRM takes a minute: just scan a QR code with your phone. Guide: {{guide_link}}',
                'subject' => 'Connect your WhatsApp in 1 minute',
                'email' => "Hi {{name}},\n\nConnecting your WhatsApp number to MsgCRM takes about a minute: open MsgCRM, go to Numbers and scan the QR code with your phone.\n\nStep-by-step guide: {{guide_link}}".$sign],
            'connected_no_plan' => ['enabled' => true, 'guide' => '/docs/billing-plans',
                'whatsapp' => 'Hi {{name}}, your WhatsApp is connected to MsgCRM 🎉 Pick a plan to start sending: {{pricing_link}}',
                'subject' => 'Your WhatsApp is connected: pick a plan',
                'email' => "Hi {{name}},\n\nYour WhatsApp is connected to MsgCRM. Pick a plan to start sending campaigns:\n{{pricing_link}}\n\nPlans explained: {{guide_link}}".$sign],
            'trial_active' => ['enabled' => true, 'guide' => '/docs/campaigns',
                'whatsapp' => 'Hi {{name}}, you have {{trial_days_left}} days left in your MsgCRM trial. Send your first campaign in a few minutes: {{guide_link}}',
                'subject' => 'Send your first WhatsApp campaign',
                'email' => "Hi {{name}},\n\nYou have {{trial_days_left}} days left in your MsgCRM trial. The quickest win: send your first campaign. This guide walks you through it in a few minutes:\n{{guide_link}}".$sign],
            'trial_ended' => ['enabled' => true, 'guide' => '/docs/billing-plans',
                'whatsapp' => 'Hi {{name}}, your MsgCRM trial has ended. Keep going with Starter ₹599 or Premium ₹799 (+ GST): {{payment_link}}',
                'subject' => 'Your MsgCRM trial has ended',
                'email' => "Hi {{name}},\n\nYour MsgCRM trial has ended. Your contacts and chats are safe. Keep going with Starter at ₹599 or Premium at ₹799 (+ GST):\n{{payment_link}}\n\nCompare plans: {{pricing_link}}".$sign],
            'payment_pending' => ['enabled' => true, 'guide' => '/docs/pay-upi',
                'whatsapp' => "Hi {{name}}, your MsgCRM payment isn't complete yet. Paying by UPI takes a minute: {{guide_link}}\nAlready paid? Reply with the UTR and we'll check it.",
                'subject' => 'Your MsgCRM payment is not complete yet',
                'email' => "Hi {{name}},\n\nYour MsgCRM payment isn't complete yet. Paying by UPI takes about a minute, step by step:\n{{guide_link}}\n\nAlready paid? Reply with the UTR / reference and we'll check it.".$sign],
            'renewal_due' => ['enabled' => true, 'guide' => '/docs/billing-plans',
                'whatsapp' => "Hi {{name}}, your MsgCRM plan renews on {{renewal_date}}. Renew now so sending doesn't pause: {{renew_link}}",
                'subject' => 'Your MsgCRM plan renews on {{renewal_date}}',
                'email' => "Hi {{name}},\n\nYour MsgCRM plan renews on {{renewal_date}}. Renew now so your campaigns and replies don't pause:\n{{renew_link}}".$sign],
            'expired' => ['enabled' => true, 'guide' => '/docs/billing-plans',
                'whatsapp' => 'Hi {{name}}, your MsgCRM plan has ended and sending is paused. Your contacts and chats are safe; renew any time: {{renew_link}}{{coupon_line}}',
                'subject' => 'We miss you at MsgCRM',
                'email' => "Hi {{name}},\n\nYour MsgCRM plan has ended, so sending is paused. Your contacts, chats and campaigns are all still there. Renew any time to pick up where you left off:\n{{renew_link}}{{coupon_line}}".$sign],
        ];
    }

    /** @return array<string, array{enabled: bool, whatsapp: string, subject: string, email: string, guide: ?string, custom: bool}> */
    public static function templates(): array
    {
        $over = json_decode((string) Settings::get('followups.templates'), true) ?: [];

        return collect(self::defaults())->map(fn ($d, $k) => [...$d, ...array_intersect_key((array) ($over[$k] ?? []), array_flip(['enabled', 'whatsapp', 'subject', 'email'])), 'custom' => isset($over[$k])])->all();
    }

    /** @param  array<string, scalar|null>  $vars */
    public static function render(string $text, array $vars): string
    {
        $out = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $text) ?? $text;

        return trim(preg_replace("/[ \t]+\n/", "\n", $out) ?? $out);
    }
}
