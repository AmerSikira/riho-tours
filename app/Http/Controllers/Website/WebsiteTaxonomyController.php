<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\ArrangementWebsiteContent;
use App\Models\WebsiteTaxonomyTerm;
use App\Services\WebsiteTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteTaxonomyController extends Controller
{
    public function __construct(private WebsiteTaxonomy $taxonomy) {}

    public function index(Request $request): Response
    {
        $field = $this->field($request);

        return Inertia::render('website/taxonomies/index', [
            ...$this->pageProps($field),
            'terms' => WebsiteTaxonomyTerm::query()->where('type', $field)->orderBy('name')->get(['id', 'name']),
            'canManage' => $request->user()->can('uređivanje aranžmana'),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('website/taxonomies/create', $this->pageProps($this->field($request)));
    }

    public function store(Request $request): RedirectResponse
    {
        $field = $this->field($request);
        $name = $this->validatedName($request, $field);
        $this->taxonomy->register($field === 'categories' ? [$name] : [], $field === 'tags' ? [$name] : [], $request->user()->id);

        return redirect($this->pageProps($field)['baseUrl'])->with('status', 'Naziv je sačuvan.');
    }

    public function edit(Request $request, WebsiteTaxonomyTerm $term): Response
    {
        $field = $this->field($request);
        abort_unless($term->type === $field, 404);

        return Inertia::render('website/taxonomies/edit', [...$this->pageProps($field), 'term' => $term->only('id', 'name')]);
    }

    public function update(Request $request, WebsiteTaxonomyTerm $term): RedirectResponse
    {
        $field = $this->field($request);
        abort_unless($term->type === $field, 404);
        $name = $this->validatedName($request, $field, $term);
        DB::transaction(function () use ($term, $field, $name, $request) {
            $this->replaceReferences($field, $term->name, $name, $request->user()->id);
            $term->update(['name' => $name, 'updated_by' => $request->user()->id]);
        });

        return redirect($this->pageProps($field)['baseUrl'])->with('status', 'Naziv je sačuvan.');
    }

    public function destroy(Request $request, WebsiteTaxonomyTerm $term): RedirectResponse
    {
        $field = $this->field($request);
        abort_unless($term->type === $field, 404);
        DB::transaction(function () use ($term, $field, $request) {
            $this->replaceReferences($field, $term->name, null, $request->user()->id);
            $term->update(['updated_by' => $request->user()->id]);
            $term->delete();
        });

        return redirect($this->pageProps($field)['baseUrl'])->with('status', 'Naziv je obrisan.');
    }

    private function field(Request $request): string
    {
        $field = (string) $request->route('field');
        $this->taxonomy->assertField($field);

        return $field;
    }

    private function pageProps(string $field): array
    {
        return [
            'baseUrl' => $field === 'categories' ? '/website/kategorije' : '/website/tagovi',
            'title' => $field === 'categories' ? 'Upravljanje kategorijama' : 'Upravljanje tagovima',
        ];
    }

    private function validatedName(Request $request, string $field, ?WebsiteTaxonomyTerm $term = null): string
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }
        $name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        foreach (WebsiteTaxonomyTerm::withTrashed()->where('type', $field)->where('id', '!=', $term?->id ?? '')->get() as $existing) {
            if (mb_strtolower($existing->name) !== mb_strtolower($name)) {
                continue;
            }
            // Reuse the existing spelling when restoring a deleted name.
            if ($existing->trashed() && $term === null) {
                return $existing->name;
            }
            throw ValidationException::withMessages(['name' => 'Ovaj naziv već postoji.']);
        }

        return $name;
    }

    /** Keep JSON name references, including restorable entries, aligned with registry changes. */
    private function replaceReferences(string $field, string $oldName, ?string $newName, string|int $userId): void
    {
        ArrangementWebsiteContent::withTrashed()->chunkById(100, function ($contents) use ($field, $oldName, $newName, $userId) {
            foreach ($contents as $content) {
                if (! in_array($oldName, $content->{$field} ?? [], true)) {
                    continue;
                }
                $names = collect($content->{$field})->map(fn ($name) => $name === $oldName ? $newName : $name)
                    ->filter(fn ($name) => $name !== null)->unique()->values()->all();
                $content->update([$field => $names, 'updated_by' => $userId]);
            }
        });
    }
}
