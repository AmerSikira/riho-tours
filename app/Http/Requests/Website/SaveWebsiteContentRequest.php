<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWebsiteContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Arrangement edit permission is enforced by the route.
    }

    protected function prepareForValidation(): void
    {
        // Multipart form data omits empty arrays; saving an empty section clears it.
        foreach (['itinerary', 'excluded_items', 'included_items', 'excursions', 'categories', 'tags', 'kept_gallery'] as $field) {
            if (! $this->has($field)) {
                $this->merge([$field => []]);
            }
        }
    }

    public function rules(): array
    {
        $content = $this->route('aranzman')->websiteContent;

        return [
            // Relinking must never overwrite another arrangement's website entry.
            'arrangement_id' => ['sometimes', 'required', 'uuid', Rule::exists('arrangements', 'id')->whereNull('deleted_at'), Rule::unique('arrangement_website_contents', 'arrangement_id')->ignore($content?->id)],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('arrangement_website_contents', 'slug')->ignore($content?->id)],
            'short_description' => ['nullable', 'string', 'max:10000'],
            'long_description' => ['nullable', 'string', 'max:200000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'itinerary' => ['present', 'array', 'max:100'],
            'itinerary.*' => ['array:title,description'],
            'itinerary.*.title' => ['required', 'string', 'max:255'],
            'itinerary.*.description' => ['nullable', 'string', 'max:50000'],
            'excluded_items' => ['present', 'array', 'max:100'],
            'included_items' => ['present', 'array', 'max:100'],
            'excursions' => ['present', 'array', 'max:100'],
            'excluded_items.*' => ['required', 'string', 'max:10000'],
            'included_items.*' => ['required', 'string', 'max:10000'],
            'excursions.*' => ['required', 'string', 'max:10000'],
            'categories' => ['present', 'array', 'max:50'],
            'tags' => ['present', 'array', 'max:50'],
            'categories.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'tags.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'main_image_upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
            'remove_main_image' => ['sometimes', 'boolean'],
            'gallery_uploads' => ['sometimes', 'array', 'max:30'],
            'gallery_uploads.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,mp4,webm', 'max:20480'],
            'kept_gallery' => ['present', 'array', 'max:100'],
            // Only paths already owned by this content can be retained.
            'kept_gallery.*' => ['string', 'distinct', Rule::in(collect($content?->gallery ?? [])->pluck('path')->all())],
        ];
    }
}
