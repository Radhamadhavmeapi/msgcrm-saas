<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-number automation: welcome, away (business hours), holiday mode, missed-call reply.
 *
 * @property array<string, mixed> $settings
 */
class NumberAutomation extends Model
{
    use BelongsToWorkspace;

    public const DEFAULTS = [
        'welcome_enabled' => false, 'welcome_text' => "Hi {{first_name|there}}! 👋 Thanks for messaging us. We'll reply shortly.", 'welcome_template_id' => null,
        'away_enabled' => false, 'away_text' => "Thanks for your message! We're closed right now and will reply when we open.", 'away_cooldown' => 120,
        'timezone' => 'Asia/Kolkata',
        'hours' => ['mon' => ['09:00', '19:00'], 'tue' => ['09:00', '19:00'], 'wed' => ['09:00', '19:00'], 'thu' => ['09:00', '19:00'], 'fri' => ['09:00', '19:00'], 'sat' => ['10:00', '17:00'], 'sun' => null],
        'holiday_enabled' => false, 'holiday_text' => "We're on holiday and will be back soon. Thank you for your patience! 🙏", 'holiday_until' => null,
        'ai_enabled' => false, 'ai_name' => 'Assistant', 'ai_tone' => 'friendly and concise', 'ai_language' => '', 'ai_instructions' => '', 'ai_threshold' => 0.7,
        'ai_handoff_text' => 'Let me get a team member to help you with that. 🙏',
        'missed_call_enabled' => false, 'missed_call_reject' => true, 'missed_call_text' => "Sorry we missed your call! 📞 Please send us a WhatsApp message and we'll help you here.",
    ];

    protected $fillable = ['workspace_id', 'wa_number_id', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public static function for(WaNumber $number): self
    {
        return static::firstOrNew(['wa_number_id' => $number->id], ['settings' => []]);
    }

    public function get(string $key): mixed
    {
        return array_key_exists($key, $this->settings ?? []) ? $this->settings[$key] : self::DEFAULTS[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function merged(): array
    {
        return [...self::DEFAULTS, ...($this->settings ?? [])];
    }

    public function isOpen(?CarbonImmutable $at = null): bool
    {
        $now = ($at ?? CarbonImmutable::now())->setTimezone($this->get('timezone') ?: 'Asia/Kolkata');
        $span = ($this->get('hours') ?? [])[strtolower($now->format('D'))] ?? null;

        if (! is_array($span) || count($span) !== 2) {
            return false;
        }

        $t = $now->format('H:i');

        return $span[1] > $span[0] ? ($t >= $span[0] && $t < $span[1]) : ($t >= $span[0] || $t < $span[1]);
    }

    public function onHoliday(?CarbonImmutable $at = null): bool
    {
        if (! $this->get('holiday_enabled')) {
            return false;
        }

        $until = $this->get('holiday_until');
        $today = ($at ?? CarbonImmutable::now())->setTimezone($this->get('timezone') ?: 'Asia/Kolkata')->toDateString();

        return ! $until || $today <= $until;
    }
}
