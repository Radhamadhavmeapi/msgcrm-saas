<?php

use App\Models\ChatForm;
use App\Models\Contact;
use App\Models\User;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Forms Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    ($this->ws)(fn () => ChatForm::create(['slug' => 'join', 'name' => 'Join', 'is_active' => true,
        'fields' => [['key' => 'name', 'label' => 'Name', 'required' => false], ['key' => 'custom.city', 'label' => 'City', 'required' => false]],
        'settings' => ['phone' => '919876543210', 'message' => 'Hi']]));
});

function submitForm($test, string $phone, array $data = [])
{
    return $test->withHeaders(['X-Inertia' => 'true'])->post('/f/join', ['phone' => $phone, 'consent' => true, 'data' => $data]);
}

test('a public submission never overwrites an existing contact or its consent', function () {
    $c = ($this->ws)(fn () => Contact::create(['phone' => '919811122233', 'name' => 'Real Name', 'custom_fields' => ['city' => 'Pune'], 'source' => 'manual']));

    submitForm($this, '+91 98111 22233', ['name' => 'Attacker', 'custom.city' => 'Hacked']);
    $c = $c->fresh();
    expect($c->name)->toBe('Real Name')->and($c->custom_fields['city'])->toBe('Pune')->and($c->opted_in_at)->toBeNull();

    // A new person is created with the form's consent.
    submitForm($this, '+91 98111 22299', ['name' => 'New Lead', 'custom.city' => 'Delhi']);
    $n = ($this->ws)(fn () => Contact::where('phone', '919811122299')->first());
    expect($n->name)->toBe('New Lead')->and($n->custom_fields['city'])->toBe('Delhi')->and($n->opt_in_source)->toBe('form:join');
});

test('a deleted contact is not restored by a public submission', function () {
    $c = ($this->ws)(fn () => Contact::create(['phone' => '919811100001', 'name' => 'Gone', 'source' => 'manual']));
    ($this->ws)(fn () => $c->delete());

    submitForm($this, '+91 98111 00001', ['name' => 'Back']);
    expect(($this->ws)(fn () => Contact::withTrashed()->find($c->id))->trashed())->toBeTrue();
});

test('submissions are capped per visitor per form', function () {
    for ($i = 0; $i < 20; $i++) {
        RateLimiter::hit('form-submit:'.ChatForm::withoutGlobalScopes()->value('id').':'.sha1('127.0.0.1'), 86400);
    }
    submitForm($this, '+91 98111 22200')->assertSessionHasErrors('phone');
});
