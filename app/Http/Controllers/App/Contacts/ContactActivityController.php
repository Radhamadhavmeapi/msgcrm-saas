<?php

namespace App\Http\Controllers\App\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Notes and tasks on a contact. Any member can add; only the author or a manager can delete a note. */
class ContactActivityController extends Controller
{
    public function storeNote(Request $request, int $contact): RedirectResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $note = ContactNote::create(['contact_id' => $row->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);
        Audit::log('contact.note_added', $row, ['note_id' => $note->id]);

        return back();
    }

    public function destroyNote(Request $request, CurrentWorkspace $current, int $contact, int $note): RedirectResponse
    {
        $row = ContactNote::where('contact_id', $contact)->findOrFail($note);
        abort_unless($row->user_id === $request->user()->id || $request->user()->can('update', $current->get()), 403);
        $row->delete();
        Audit::log('contact.note_deleted', Contact::find($contact), ['note_id' => $note]);

        return back();
    }

    public function storeTask(Request $request, CurrentWorkspace $current, int $contact): RedirectResponse
    {
        $row = Contact::visible()->findOrFail($contact);
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'due_at' => ['nullable', 'date'], 'user_id' => ['nullable', 'integer']]);

        if (isset($data['user_id']) && ! $current->get()->users()->whereKey($data['user_id'])->exists()) {
            throw ValidationException::withMessages(['user_id' => __('Choose a member of this workspace.')]);
        }

        $task = ContactTask::create(['contact_id' => $row->id, 'created_by' => $request->user()->id, 'user_id' => $data['user_id'] ?? $request->user()->id, 'title' => $data['title'], 'due_at' => $data['due_at'] ?? null]);
        Audit::log('contact.task_added', $row, ['task_id' => $task->id]);

        return back();
    }

    public function toggleTask(int $contact, int $task): RedirectResponse
    {
        $row = ContactTask::where('contact_id', $contact)->findOrFail($task);
        $row->forceFill(['done_at' => $row->done_at ? null : now()])->save();

        return back();
    }

    public function destroyTask(int $contact, int $task): RedirectResponse
    {
        ContactTask::where('contact_id', $contact)->findOrFail($task)->delete();

        return back();
    }
}
