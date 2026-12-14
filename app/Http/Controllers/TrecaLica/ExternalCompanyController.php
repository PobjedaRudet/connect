<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrecaLica\ExternalCompanyRequest;
use App\Models\ExternalCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExternalCompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $companies = ExternalCompany::query()
            ->withCount(['thirdParties', 'vehicles', 'announcements'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('jib', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->orderByDesc('active')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ExternalCompany $company) => [
                'id' => (int) $company->id,
                'name' => $company->name,
                'contact_person' => $company->contact_person,
                'phone' => $company->phone,
                'email' => $company->email,
                'jib' => $company->jib,
                'note' => $company->note,
                'active' => (bool) $company->active,
                'persons_count' => (int) $company->third_parties_count,
                'vehicles_count' => (int) $company->vehicles_count,
                'announcements_count' => (int) $company->announcements_count,
            ]);

        return Inertia::render('TrecaLica/Firme/Index', [
            'companies' => $companies,
            'filters' => ['q' => $search],
        ]);
    }

    public function store(ExternalCompanyRequest $request): RedirectResponse
    {
        ExternalCompany::query()->create($request->validated());

        return back()->with('success', 'Firma je dodana.');
    }

    public function update(ExternalCompanyRequest $request, ExternalCompany $externalCompany): RedirectResponse
    {
        $externalCompany->update($request->validated());

        return back()->with('success', 'Podaci o firmi su sačuvani.');
    }
}
