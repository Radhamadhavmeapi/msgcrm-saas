<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** A sub-admin with the given admin permissions (e.g. ['users.view', 'payments.manage']). */
function adminWith(array $permissions): \App\Models\User
{
    $role = \App\Models\AdminRole::create(['name' => 'Role '.uniqid(), 'permissions' => $permissions]);

    return \App\Models\User::factory()->create(['admin_role_id' => $role->id]);
}

/**
 * The agent permissions from before Team phase 2 (agents could view most modules and use Quick Send). Since then
 * agents default to Live Chat + contacts; tests of a "working agent" grant these through the owner's role matrix.
 */
function legacyAgentPermissions(\App\Models\Workspace $workspace): void
{
    $levels = [];
    foreach (array_keys(\App\Support\Permissions\WorkspacePermissions::MODULES) as $m) {
        $levels[$m] = in_array($m, ['developer', 'integrations', 'billing', 'reports'], true) ? null
            : (in_array($m, ['pipeline', 'contacts', 'templates', 'quick_send', 'inbox', 'groups', 'ai'], true) ? 'manage' : 'view');
    }
    $workspace->forceFill(['role_permissions' => [...($workspace->role_permissions ?? []), 'agent' => $levels]])->save();
}
