<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Arrangement;
use App\Models\ArrangementWebsiteContent;
use App\Services\WebsiteTaxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteArrangementsController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $contents = ArrangementWebsiteContent::query()
            ->select(['id', 'arrangement_id', 'title', 'slug', 'status', 'updated_at'])
            ->whereHas('arrangement')
            ->with('arrangement:id,sifra,naziv_putovanja')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhereHas('arrangement', fn ($query) => $query->where('naziv_putovanja', 'like', "%{$search}%")
                        ->orWhere('sifra', 'like', "%{$search}%"));
            }))
            ->orderBy('title')->orderBy('id')->paginate(15)->withQueryString();

        return Inertia::render('website/arrangements/index', [
            'arrangements' => $contents,
            'filters' => ['search' => $search],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request, WebsiteTaxonomy $taxonomy): Response
    {
        $request->validate(['arrangement_id' => ['nullable', 'uuid']]);
        $arrangement = $request->filled('arrangement_id')
            ? Arrangement::query()->findOrFail($request->input('arrangement_id')) : null;

        if ($arrangement?->websiteContent) {
            return $this->edit($arrangement, $taxonomy);
        }

        return Inertia::render('website/arrangements/create', $this->formProps($arrangement, $taxonomy));
    }

    public function edit(Arrangement $aranzman, WebsiteTaxonomy $taxonomy): Response
    {
        abort_unless($aranzman->websiteContent, 404);

        return Inertia::render('website/arrangements/edit', $this->formProps($aranzman, $taxonomy));
    }

    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $search = trim((string) $request->string('q'));
        if ($search === '') {
            return response()->json(['data' => []]);
        }

        $arrangements = Arrangement::query()
            ->where(fn ($query) => $query->where('naziv_putovanja', 'like', "%{$search}%")
                ->orWhere('sifra', 'like', "%{$search}%"))
            ->withExists('websiteContent')->orderBy('naziv_putovanja')->orderBy('id')->limit(20)
            ->get(['id', 'sifra', 'naziv_putovanja', 'plan_putovanja'])
            ->map(fn (Arrangement $arrangement) => [
                'id' => $arrangement->id,
                'sifra' => $arrangement->sifra,
                'naziv_putovanja' => $arrangement->naziv_putovanja,
                'plan_putovanja' => $arrangement->plan_putovanja,
                'has_website_content' => (bool) $arrangement->website_content_exists,
            ]);

        return response()->json(['data' => $arrangements]);
    }

    private function formProps(?Arrangement $arrangement, WebsiteTaxonomy $taxonomy): array
    {
        return [
            'aranzman' => $arrangement?->only(['id', 'sifra', 'naziv_putovanja', 'plan_putovanja']),
            'websiteContent' => $arrangement?->websiteContent,
            'websiteCategories' => $taxonomy->options('categories'),
            'websiteTags' => $taxonomy->options('tags'),
            'status' => session('status'),
        ];
    }
}
