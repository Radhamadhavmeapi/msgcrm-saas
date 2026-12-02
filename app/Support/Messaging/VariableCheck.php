<?php

namespace App\Support\Messaging;

use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

/** Save-time guard: a message may only use variables something fills (else it would go out empty). */
class VariableCheck
{
    /**
     * @param  array<string, string|null>  $fields  validation key => text
     * @param  list<string>  $extraKeys  variables this message box fills itself
     */
    public static function assert(array $fields, ?Workspace $ws = null, array $extraKeys = []): void
    {
        $errors = [];
        foreach ($fields as $key => $text) {
            if ($text !== null && $text !== '' && ($unknown = Variables::unknown($text, $ws, $extraKeys))) {
                $errors[$key] = trans_choice('Unknown variable :list. Pick one from All variables or fix the spelling.|Unknown variables :list. Pick them from All variables or fix the spelling.', count($unknown), [
                    'list' => implode(', ', array_map(fn ($k) => '{{'.$k.'}}', $unknown)),
                ]);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
