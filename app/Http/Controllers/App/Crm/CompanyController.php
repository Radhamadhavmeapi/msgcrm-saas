<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Companies: contacts (and deals) grouped under a company. */
class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $q = Company::query()->withCount(['contacts', 'deals as open_deals_count' => fn ($d) => $d->where('status', 'open')])
            ->withSum(['deals as open_value' => fn ($d) => $d->where('status', 'open')], 'value');
        ($term = trim((string) $request->query('q'))) !== '' && $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%');

        return Inertia::render('contacts/companies', [
            'companies' => $q->orderBy('name')->paginate(50)->withQueryString()->through(fn (Company $c) => [
                ...$c->only(['id', 'name', 'domain', 'phone', 'email', 'gstin', 'address', 'notes']),
                'contacts' => $c->contacts_count, 'open_deals' => $c->open_deals_count, 'open_value' => round((float) $c->open_value, 2),
            ]),
            'filters' => $request->only('q'),
            'unlinked' => Contact::whereNull('company_id')->whereNotNull('company')->where('company', '!=', '')->distinct()->count('company'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $c = Company::create($this->validated($request));
        Audit::log('company.created', $c, ['name' => $c->name]);

        return back()->with('success', __('Company saved.'));
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        Company::findOrFail($company)->update($this->validated($request, $company));

        return back()->with('success', __('Company saved.'));
    }

    public function destroy(int $company): RedirectResponse
    {
        $c = Company::findOrFail($company);
        $c->delete();
        Contact::where('company_id', $c->id)->update(['company_id' => null]);
        Audit::log('company.deleted', $c, ['name' => $c->name]);

        return back()->with('success', __('Company deleted. Its contacts are kept.'));
    }

    /** Create companies from the free-text "company" field of contacts and link them. */
    public function link(): RedirectResponse
    {
        $n = 0;
        Contact::whereNull('company_id')->whereNotNull('company')->where('company', '!=', '')->get(['id', 'company'])->groupBy(fn ($c) => mb_strtolower(trim($c->company)))
            ->each(function ($group) use (&$n) {
                $name = trim($group->first()->company);
                $company = Company::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? Company::create(['name' => $name]);
                Contact::whereIn('id', $group->pluck('id'))->update(['company_id' => $company->id]);
                $n += $group->count();
            });

        return back()->with('success', trans_choice(':count contact linked to a company.|:count contacts linked to companies.', $n, ['count' => $n]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('companies', 'name')->where('workspace_id', app(\App\Support\Tenancy\CurrentWorkspace::class)->id())->whereNull('deleted_at')->ignore($id)],
            'domain' => ['nullable', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:150'],
            'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'], 'address' => ['nullable', 'string', 'max:300'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
