<?php

namespace App\Support\Settings;

use App\Support\Branding\Brand;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Editable transactional emails (Admin -> Settings -> Email templates). Subject and body use
 * {{variables}}; the body is Markdown. Variable values are HTML-escaped before rendering.
 */
class MailTemplates
{
    public const COMMON_VARS = ['app_name', 'support_email'];

    public const TEMPLATES = [
        'verification' => [
            'label' => 'Email verification',
            'vars' => ['name', 'action_url'],
            'subject' => 'Verify your email for {{app_name}}',
            'body' => "Hi {{name}},\n\nPlease confirm your email address to finish setting up your {{app_name}} account.\n\nIf you did not create an account, you can ignore this email.",
            'action' => 'Verify email',
        ],
        'welcome' => [
            'label' => 'Welcome',
            'vars' => ['name', 'email', 'workspace', 'action_url'],
            'subject' => 'Welcome to {{app_name}}',
            'body' => "Hi {{name}},\n\nYour account is ready. Your workspace **{{workspace}}** is waiting for you: connect a WhatsApp number to get started.\n\nNeed help? Write to {{support_email}}.",
            'action' => 'Open {{app_name}}',
        ],
        'password_reset' => [
            'label' => 'Password reset',
            'vars' => ['name', 'action_url', 'expires_minutes'],
            'subject' => 'Reset your {{app_name}} password',
            'body' => "Hi {{name}},\n\nWe received a request to reset your password. The link is valid for {{expires_minutes}} minutes.\n\nIf you did not ask for this, no action is needed.",
            'action' => 'Reset password',
        ],
        'invite' => [
            'label' => 'Workspace invitation',
            'vars' => ['inviter', 'workspace', 'role', 'action_url', 'expires_days'],
            'subject' => 'You are invited to {{workspace}}',
            'body' => "{{inviter}} invited you to join **{{workspace}}** on {{app_name}} as {{role}}.\n\nThis invitation expires in {{expires_days}} days.",
            'action' => 'Accept invitation',
        ],
        'number_disconnected' => [
            'label' => 'Number disconnected',
            'vars' => ['number', 'workspace', 'reason', 'action_url'],
            'subject' => 'WhatsApp number {{number}} disconnected',
            'body' => "We could not keep **{{number}}** ({{workspace}}) connected and stopped retrying.\n\nOpen Numbers and reconnect it. Campaigns using it are paused until then.",
            'action' => 'Open Numbers',
        ],
        'payment_received' => [
            'label' => 'Payment received',
            'vars' => ['name', 'amount', 'method', 'reference', 'workspace'],
            'subject' => 'We received your payment of {{amount}}',
            'body' => "Hi {{name}},\n\nWe received your payment of **{{amount}}** by {{method}} (reference {{reference}}) for {{workspace}}. We will confirm it shortly.",
            'action' => null,
        ],
        'payment_approved' => [
            'label' => 'Payment approved',
            'vars' => ['name', 'amount', 'plan', 'expires_at', 'workspace', 'action_url'],
            'subject' => 'Payment approved: {{plan}} is active',
            'body' => "Hi {{name}},\n\nYour payment of **{{amount}}** is approved. {{workspace}} is on **{{plan}}** until {{expires_at}}.",
            'action' => 'View billing',
        ],
        'payment_rejected' => [
            'label' => 'Payment rejected',
            'vars' => ['name', 'amount', 'method', 'reference', 'reason', 'workspace', 'action_url'],
            'subject' => 'We could not confirm your payment of {{amount}}',
            'body' => "Hi {{name}},\n\nWe could not confirm your {{method}} payment of **{{amount}}** (reference {{reference}}) for {{workspace}}.\n\nReason: {{reason}}\n\nPlease check the details and submit it again, or contact {{support_email}}.",
            'action' => 'Open billing',
        ],
        'plan_expiry' => [
            'label' => 'Plan expiring',
            'vars' => ['name', 'plan', 'expires_at', 'days_left', 'workspace', 'action_url'],
            'subject' => 'Your {{plan}} plan expires in {{days_left}} days',
            'body' => "Hi {{name}},\n\n{{workspace}} is on **{{plan}}**, which expires on {{expires_at}}. Renew to keep sending without interruption.",
            'action' => 'Renew now',
        ],
        'plan_expired' => [
            'label' => 'Plan expired',
            'vars' => ['name', 'plan', 'workspace', 'action_url'],
            'subject' => 'Your {{plan}} plan has expired',
            'body' => "Hi {{name}},\n\n{{workspace}}'s **{{plan}}** plan has expired, so sending is paused. Your data is safe: renew to continue where you left off.",
            'action' => 'Renew now',
        ],
    ];

    /**
     * @param  array<string, scalar|null>  $vars
     * @return array{subject: string, body: string, action: string|null}
     */
    public static function render(string $name, array $vars, ?array $override = null): array
    {
        $brand = app(Brand::class);
        $vars = ['app_name' => $brand->appName, 'support_email' => $brand->supportEmail ?? '', ...$vars];

        $subject = $override['subject'] ?? Settings::get("templates.{$name}.subject");
        $body = $override['body'] ?? Settings::get("templates.{$name}.body");
        $action = array_key_exists('action', $override ?? []) ? $override['action'] : Settings::get("templates.{$name}.action");

        $fill = function (?string $text, bool $escape) use ($vars): ?string {
            if ($text === null) {
                return null;
            }

            return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($vars, $escape) {
                $value = (string) ($vars[$m[1]] ?? '');

                return $escape ? e($value) : $value;
            }, $text);
        };

        return [
            'subject' => strip_tags((string) $fill($subject, false)),
            'body' => (string) $fill($body, true),
            'action' => $fill($action, true),
        ];
    }

    /**
     * @param  array<string, scalar|null>  $vars
     */
    public static function message(string $name, array $vars, ?array $override = null): MailMessage
    {
        $t = self::render($name, $vars, $override);

        return (new MailMessage)
            ->subject($t['subject'])
            ->markdown('mail.template', [
                'body' => $t['body'],
                'actionText' => $t['action'],
                'actionUrl' => $vars['action_url'] ?? null,
            ]);
    }
}
