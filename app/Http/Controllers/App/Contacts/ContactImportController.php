<?php

namespace App\Http\Controllers\App\Contacts;

use App\Http\Controllers\Controller;
use App\Jobs\ImportContacts;
use App\Models\ContactImport;
use App\Models\CustomField;
use App\Models\Tag;
use App\Support\Audit;
use App\Support\Contacts\SpreadsheetReader;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Import wizard: upload -> map columns + preview -> background job with progress -> error report. */
class ContactImportController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $this->authorize('update', $current->get());

        return Inertia::render('contacts/import', [
            'imports' => ContactImport::latest('id')->limit(10)->get()->map->toCard(),
            'current' => null,
        ]);
    }

    public function upload(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $request->validate(['file' => ['required', 'file', 'max:20480', 'extensions:csv,txt,xlsx']]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $path = $file->storeAs('imports/'.$current->id(), Str::uuid().'.'.$ext, 'local');

        try {
            $preview = SpreadsheetReader::preview(Storage::disk('local')->path($path), $ext, 0);
        } catch (Throwable) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => __('The file could not be read. Check it is a valid CSV or XLSX.')]);
        }

        if ($preview['headers'] === [] || $preview['total'] === 0) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => __('The file has no data rows. The first row must be column headings.')]);
        }

        $import = ContactImport::create([
            'user_id' => $request->user()->id,
            'file_path' => $path,
            'original_name' => mb_substr(preg_replace('/[^\w.\- ]/u', '_', $file->getClientOriginalName()), 0, 191),
            'total' => $preview['total'],
        ]);

        return redirect()->route('contacts.import.show', $import->id);
    }

    public function show(Request $request, CurrentWorkspace $current, int $import): Response
    {
        $this->authorize('update', $current->get());
        $row = ContactImport::findOrFail($import);
        $preview = $row->status === 'pending'
            ? SpreadsheetReader::preview(Storage::disk('local')->path($row->file_path), pathinfo($row->file_path, PATHINFO_EXTENSION))
            : null;

        return Inertia::render('contacts/import', [
            'imports' => ContactImport::latest('id')->limit(10)->get()->map->toCard(),
            'current' => [
                ...$row->toCard(),
                'headers' => $preview['headers'] ?? [],
                'sample' => $preview['sample'] ?? [],
                'suggested' => $preview ? $this->suggest($preview['headers']) : [],
            ],
            'fields' => CustomField::orderBy('sort')->get(['key', 'label']),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
        ]);
    }

    public function start(Request $request, CurrentWorkspace $current, int $import): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = ContactImport::where('status', 'pending')->findOrFail($import);
        $data = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['string', 'max:60', 'regex:/^(skip|phone|name|email|company|tags|stage|field:[a-z0-9_]+)$/'],
            'duplicates' => ['required', Rule::in(['skip', 'fill', 'overwrite'])],
            'tag_ids' => ['array'],
            'tag_ids.*' => ['integer'],
            'opt_in' => ['boolean'],
            'region' => ['nullable', 'regex:/^[A-Z]{2}$/'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => __('Confirm that these contacts agreed to receive messages from your business.')]);

        if (! in_array('phone', $data['mapping'], true)) {
            throw ValidationException::withMessages(['mapping' => __('Choose which column has the phone number.')]);
        }

        $row->forceFill([
            'mapping' => $data['mapping'],
            'options' => ['duplicates' => $data['duplicates'], 'tag_ids' => $data['tag_ids'] ?? [], 'opt_in' => (bool) ($data['opt_in'] ?? false), 'region' => $data['region'] ?? 'IN', 'consent_at' => now()->toIso8601String(), 'consent_by' => $request->user()->id],
            'status' => 'queued',
        ])->save();
        ImportContacts::dispatch($row->id);
        Audit::log('contact.import_started', $row, ['rows' => $row->total]);

        return redirect()->route('contacts.import.show', $row->id);
    }

    public function errors(CurrentWorkspace $current, int $import): StreamedResponse
    {
        $this->authorize('update', $current->get());
        $row = ContactImport::findOrFail($import);
        abort_unless($row->error_file_path && Storage::disk('local')->exists($row->error_file_path), 404);

        return Storage::disk('local')->download($row->error_file_path, 'import-'.$row->id.'-errors.csv');
    }

    public function sample(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "phone,name,email,company,tags\n+91 98765 43210,Asha Rao,asha@example.com,Rao Traders,vip;diwali\n09812345678,Vikram Singh,,,\n";
        }, 'contacts-sample.csv', ['Content-Type' => 'text/csv']);
    }

    /** Guess a target per column from its heading. @param list<string> $headers @return array<int, string> */
    private function suggest(array $headers): array
    {
        $fields = CustomField::pluck('key', 'label')->mapWithKeys(fn ($k, $l) => [mb_strtolower($l) => $k]);
        $out = [];

        foreach ($headers as $i => $h) {
            $k = mb_strtolower(trim($h));
            $out[$i] = match (true) {
                (bool) preg_match('/phone|mobile|whatsapp|number|contact no|फ़ोन|मोबाइल/u', $k) => 'phone',
                (bool) preg_match('/e-?mail/', $k) => 'email',
                (bool) preg_match('/company|business|firm|organi[sz]ation/', $k) => 'company',
                (bool) preg_match('/^tags?$|labels?|groups?/', $k) => 'tags',
                (bool) preg_match('/stage|status/', $k) => 'stage',
                (bool) preg_match('/name|नाम/u', $k) => 'name',
                isset($fields[$k]) => 'field:'.$fields[$k],
                default => 'skip',
            };
        }

        // Only one column can be the phone.
        $first = array_search('phone', $out, true);
        foreach ($out as $i => $t) {
            if ($t === 'phone' && $i !== $first) {
                $out[$i] = 'skip';
            }
        }

        return $out;
    }
}
