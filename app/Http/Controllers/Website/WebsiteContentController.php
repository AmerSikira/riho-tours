<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\SaveWebsiteContentRequest;
use App\Models\Arrangement;
use App\Models\ArrangementWebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class WebsiteContentController extends Controller
{
    public function index()
    {
        return Inertia::render('website/index', [
            'contents' => ArrangementWebsiteContent::query()->whereHas('arrangement')->with('arrangement:id,sifra,naziv_putovanja')->latest()->paginate(20),
        ]);
    }

    public function search(Request $request)
    {
        $search = mb_substr(trim((string) $request->string('q')), 0, 100);

        return Arrangement::query()->where(function ($query) use ($search) {
            $query->where('naziv_putovanja', 'like', "%{$search}%")->orWhere('sifra', 'like', "%{$search}%");
        })->orderBy('naziv_putovanja')->limit(20)->get(['id', 'sifra', 'naziv_putovanja']);
    }

    public function create()
    {
        return Inertia::render('website/edit', ['arrangement' => null, 'content' => null, 'categories' => [], 'tags' => []]);
    }

    public function edit(Arrangement $aranzman)
    {
        $contents = ArrangementWebsiteContent::query()->get(['categories', 'tags']);

        return Inertia::render('website/edit', [
            'arrangement' => $aranzman->only('id', 'sifra', 'naziv_putovanja', 'plan_putovanja'),
            'content' => $aranzman->websiteContent,
            'categories' => $contents->pluck('categories')->flatten()->unique()->sort()->values(),
            'tags' => $contents->pluck('tags')->flatten()->unique()->sort()->values(),
        ]);
    }

    public function save(SaveWebsiteContentRequest $request, Arrangement $aranzman)
    {
        $data = $request->safe()->except(['main_image_upload', 'gallery_uploads', 'kept_gallery', 'remove_main_image']);
        $content = $aranzman->websiteContent;
        $oldPaths = collect($content?->gallery ?? [])->pluck('path')->push($content?->main_image)->filter()->all();
        $newPaths = [];

        try {
            $data['main_image'] = $request->boolean('remove_main_image') ? null : $content?->main_image;
            if ($file = $request->file('main_image_upload')) {
                $data['main_image'] = $file->store('website/'.$aranzman->id, 'public');
                if ($data['main_image'] === false) {
                    throw new \RuntimeException('Unable to store the website main image.');
                }
                $newPaths[] = $data['main_image'];
            }
            $data['gallery'] = collect($content?->gallery ?? [])->whereIn('path', $request->input('kept_gallery', []))->values()->all();
            foreach ($request->file('gallery_uploads', []) as $file) {
                $path = $file->store('website/'.$aranzman->id, 'public');
                if ($path === false) {
                    throw new \RuntimeException('Unable to store website gallery media.');
                }
                $newPaths[] = $path;
                $data['gallery'][] = ['path' => $path, 'type' => str_starts_with($file->getMimeType(), 'video/') ? 'video' : 'image'];
            }
            foreach (['short_description', 'long_description'] as $field) {
                $data[$field] = $this->cleanHtml($data[$field] ?? '');
            }
            foreach ($data['itinerary'] as &$day) {
                $day['description'] = $this->cleanHtml($day['description'] ?? '');
            }
            unset($day);
            foreach (['excluded_items', 'included_items', 'excursions'] as $field) {
                $data[$field] = array_map($this->cleanHtml(...), $data[$field]);
            }
            DB::transaction(function () use ($aranzman, $content, $data, $request) {
                $aranzman->websiteContent()->updateOrCreate([], [
                    ...$data, 'created_by' => $content?->created_by ?? $request->user()->id, 'updated_by' => $request->user()->id,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newPaths);
            throw $exception;
        }

        $keptPaths = collect($data['gallery'])->pluck('path')->push($data['main_image'])->filter()->all();
        Storage::disk('public')->delete(array_values(array_diff($oldPaths, $keptPaths)));

        return back()->with('status', 'Website informacije su sačuvane.');
    }

    private function cleanHtml(string $html): string
    {
        // Preserve editor formatting while removing executable elements and attributes.
        $html = strip_tags($html, '<p><br><strong><b><em><i><h1><h2><h3><ul><ol><li><blockquote><hr><s><code><pre>');

        return preg_replace('/<(\w+)\b[^>]*>/', '<$1>', $html) ?? '';
    }
}
