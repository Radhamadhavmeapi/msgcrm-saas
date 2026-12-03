<?php

namespace App\Support\Marketing;

use App\Support\Settings\Settings;

/**
 * Qualified or not a fit (rules in Admin → Settings → Marketing leads): blocked business types
 * (student, job seeker, personal use…) and blocked words in the free-text answers (job, loan…).
 */
class LeadQualifier
{
    /**
     * @param  array<string, mixed>  $lead  validated form fields
     * @return list<string> reasons ("business_type:student", "keyword:loan"); empty = qualified
     */
    public static function reasons(array $lead): array
    {
        $reasons = [];
        $type = self::slug((string) ($lead['business_type'] ?? ''));
        $blocked = array_map(fn ($t) => self::slug($t), SpamChecks::lines((string) Settings::get('marketing.disqualify_business_types')));
        if ($type !== '' && in_array($type, $blocked, true)) {
            $reasons[] = "business_type:{$type}";
        }

        $text = mb_strtolower(implode(' ', array_filter([
            $lead['business_name'] ?? null, $lead['message'] ?? null, $lead['city'] ?? null,
            implode(' ', (array) ($lead['interests'] ?? [])), implode(' ', (array) ($lead['services'] ?? [])),
        ])));
        foreach (SpamChecks::lines((string) Settings::get('marketing.disqualify_keywords')) as $word) {
            // Whole words only: "job" must not match "jobwork" or "Jobanputra Sweets".
            if (preg_match('/(?<![\pL\pN])'.preg_quote($word, '/').'(?![\pL\pN])/u', $text)) {
                $reasons[] = "keyword:{$word}";
            }
        }

        return array_values(array_unique($reasons));
    }

    /** "Job seeker" / "job-seeker" → "job_seeker". */
    public static function slug(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($s))), '_');
    }
}
