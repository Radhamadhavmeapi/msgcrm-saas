<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Support\Phone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
        // Own WhatsApp number for notifications: stored normalised (country code + number, +91 default).
        if ($this->has('phone')) {
            $raw = trim((string) $this->input('phone'));
            $this->merge(['phone' => $raw === '' ? null : (Phone::normalize($raw) ?? $raw)]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $changing = is_string($this->input('email')) && Str::lower($this->input('email')) !== Str::lower((string) $this->user()->email);

        // Changing the login email is an account takeover path: it needs the password.
        return [
            ...$this->profileRules($this->user()->id),
            'current_password' => [$changing ? 'required' : 'nullable', 'string', 'current_password'],
            'phone' => ['nullable', 'string', 'regex:/^\d{8,15}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.regex' => __('Enter a valid WhatsApp number with country code, e.g. +91 98765 43210.')];
    }
}
