<?php

use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Tag;
use App\Models\User;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
});

function csvUpload(string $body): UploadedFile
{
    return UploadedFile::fake()->createWithContent('leads.csv', $body);
}

test('import wizard: upload, suggested mapping, background import with dedupe and error report', function () {
    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => Contact::create(['phone' => '919876543210', 'name' => 'Existing', 'email' => null, 'opted_out_at' => now()]));

    $csv = "Mobile Number,Full Name,Email,Tags\n98765 43210,Asha,asha@example.com,vip\n09812345678,Vikram,,vip;new\nnot-a-phone,Bad,,\n+91 98123 45678,Dupe,,\n";
    $this->actingAs($this->owner)->post('/contacts/import', ['file' => csvUpload($csv)])->assertRedirect();
    $import = ContactImport::withoutGlobalScopes()->first();
    expect($import->total)->toBe(4);

    $this->actingAs($this->owner)->get("/contacts/import/{$import->id}")->assertInertia(fn (Assert $p) => $p->component('contacts/import')
        ->where('current.headers', ['Mobile Number', 'Full Name', 'Email', 'Tags'])
        ->where('current.suggested', ['phone', 'name', 'email', 'tags'])->has('current.sample', 4));

    $this->actingAs($this->owner)->post("/contacts/import/{$import->id}/start", ['mapping' => ['phone', 'name', 'email', 'tags'], 'duplicates' => 'fill'])->assertSessionHasErrors('consent'); // the tick is required
    $this->actingAs($this->owner)->post("/contacts/import/{$import->id}/start", ['mapping' => ['skip', 'name', 'email', 'tags'], 'duplicates' => 'fill', 'consent' => true])->assertSessionHasErrors('mapping');
    $this->actingAs($this->owner)->post("/contacts/import/{$import->id}/start", ['mapping' => ['phone', 'name', 'email', 'tags'], 'duplicates' => 'fill', 'opt_in' => true, 'consent' => true])->assertRedirect();

    $import->refresh();
    expect($import)->status->toBe('done')->created_count->toBe(1)->updated_count->toBe(1)->failed_count->toBe(1)->skipped_count->toBe(1);
    $existing = Contact::withoutGlobalScopes()->where('phone', '919876543210')->first();
    expect($existing->name)->toBe('Existing')->and($existing->email)->toBe('asha@example.com')
        ->and($existing->opted_out_at)->not->toBeNull()->and($existing->opted_in_at)->toBeNull(); // opt-out survives import
    expect(Contact::withoutGlobalScopes()->where('phone', '919812345678')->first()->opted_in_at)->not->toBeNull();
    expect(Tag::withoutGlobalScopes()->pluck('name')->sort()->values()->all())->toBe(['new', 'vip']);

    $errors = $this->actingAs($this->owner)->get("/contacts/import/{$import->id}/errors")->assertOk()->streamedContent();
    expect($errors)->toContain('not-a-phone')->toContain('Duplicate of row 3');
});

test('rejects unreadable or empty files and other workspaces\' imports', function () {
    $this->actingAs($this->owner)->post('/contacts/import', ['file' => csvUpload("phone\n")])->assertSessionHasErrors('file');
    $this->actingAs($this->owner)->post('/contacts/import', ['file' => UploadedFile::fake()->create('x.pdf', 10)])->assertSessionHasErrors('file');

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->post('/contacts/import', ['file' => csvUpload("phone\n9876543210\n")]);
    $theirs = ContactImport::withoutGlobalScopes()->first();
    $this->actingAs($this->owner)->get("/contacts/import/{$theirs->id}")->assertNotFound();
    $this->actingAs($this->owner)->get("/contacts/import/{$theirs->id}/errors")->assertNotFound();
});
