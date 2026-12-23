<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\SaveWebsiteContentRequest;
use App\Models\Arrangement;
use App\Services\WebsiteTaxonomy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WebsiteContentController extends Controller
{
    public function save(SaveWebsiteContentRequest $request, Arrangement $aranzman, WebsiteTaxonomy $taxonomy)
    {
        $data = $request->safe()->except(['main_image_upload', 'gallery_uploads', 'kept_gallery', 'remove_main_image', 'arrangement_id']);
        $content = $aranzman->websiteContent;
        $target = $request->filled('arrangement_id')
            ? Arrangement::query()->findOrFail($request->input('arrangement_id')) : $aranzman;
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
            DB::transaction(function () use ($target, $content, $data, $request, $taxonomy) {
                $attributes = [
                    ...$data, 'arrangement_id' => $target->id,
                    'created_by' => $content?->created_by ?? $request->user()->id,
                    'updated_by' => $request->user()->id,
                ];
                if ($content) {
                    $content->update($attributes);
                } else {
                    $target->websiteContent()->create($attributes);
                }
                $taxonomy->register($data['categories'], $data['tags'], $request->user()->id);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newPaths);
            throw $exception;
        }

        $keptPaths = collect($data['gallery'])->pluck('path')->push($data['main_image'])->filter()->all();
        Storage::disk('public')->delete(array_values(array_diff($oldPaths, $keptPaths)));

        return redirect()->route('website.arrangements.edit', $target)->with('status', 'Website informacije su sačuvane.');
    }

    private function cleanHtml(string $html): string
    {
        // Preserve editor formatting while removing executable elements and attributes.
        $html = strip_tags($html, '<p><br><strong><b><em><i><h1><h2><h3><ul><ol><li><blockquote><hr><s><code><pre>');

        return preg_replace('/<(\w+)\b[^>]*>/', '<$1>', $html) ?? '';
    }
}
