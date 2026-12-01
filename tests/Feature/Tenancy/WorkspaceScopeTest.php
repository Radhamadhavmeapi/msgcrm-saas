<?php

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\TenancyProbe;

beforeEach(function () {
    Schema::create('tenancy_probes', function (Blueprint $table) {
        $table->id();
        $table->foreignId('workspace_id');
        $table->string('label');
        $table->timestamps();
    });

    $this->a = Workspace::factory()->create(['name' => 'A']);
    $this->b = Workspace::factory()->create(['name' => 'B']);
    $this->tenant = app(CurrentWorkspace::class);

    $this->tenant->runAs($this->a, fn () => TenancyProbe::create(['label' => 'a-secret']));
    $this->tenant->runAs($this->b, fn () => TenancyProbe::create(['label' => 'b-secret']));
});

test('queries only see the current workspace', function () {
    $this->tenant->set($this->a);

    expect(TenancyProbe::pluck('label')->all())->toBe(['a-secret'])
        ->and(TenancyProbe::count())->toBe(1)
        ->and(TenancyProbe::where('label', 'b-secret')->exists())->toBeFalse();
});

test('a record of another workspace cannot be fetched by id', function () {
    $bId = TenancyProbe::withoutGlobalScope(WorkspaceScope::class)->where('label', 'b-secret')->value('id');

    $this->tenant->set($this->a);

    expect(TenancyProbe::find($bId))->toBeNull();
    expect(fn () => TenancyProbe::findOrFail($bId))->toThrow(ModelNotFoundException::class);
});

test('updates and deletes cannot reach another workspace', function () {
    $this->tenant->set($this->a);

    TenancyProbe::query()->update(['label' => 'changed']);
    TenancyProbe::query()->delete();

    $b = TenancyProbe::withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->b->id)->first();
    expect($b->label)->toBe('b-secret');
});

test('with no current workspace nothing is returned (fail closed)', function () {
    $this->tenant->set(null);

    expect(TenancyProbe::count())->toBe(0);
});

test('new records get the current workspace and cannot target another one', function () {
    $this->tenant->set($this->a);

    expect(TenancyProbe::create(['label' => 'new'])->workspace_id)->toBe($this->a->id);
    expect(fn () => TenancyProbe::create(['label' => 'x', 'workspace_id' => $this->b->id]))->toThrow(LogicException::class);
});

test('creating without a workspace is refused', function () {
    $this->tenant->set(null);

    expect(fn () => TenancyProbe::create(['label' => 'orphan']))->toThrow(LogicException::class);
});

test('the request uses the signed-in user\'s workspace', function () {
    $user = User::factory()->withWorkspace()->create();
    $own = $user->fresh()->currentWorkspace;

    $this->actingAs($user)->get('/dashboard')->assertOk();

    expect(app(CurrentWorkspace::class)->id())->toBe($own->id);
});
