<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ArrangementWebsiteContent extends Model
{
    use Auditable, HasUuids, SoftDeletes;

    protected $fillable = [
        'arrangement_id', 'title', 'slug', 'short_description', 'long_description',
        'itinerary', 'excluded_items', 'included_items', 'excursions', 'main_image',
        'gallery', 'categories', 'tags', 'status', 'created_by', 'updated_by',
    ];

    protected $appends = ['main_image_url', 'gallery_media'];

    protected function casts(): array
    {
        return array_fill_keys(['itinerary', 'excluded_items', 'included_items', 'excursions', 'gallery', 'categories', 'tags'], 'array');
    }

    public function arrangement(): BelongsTo
    {
        return $this->belongsTo(Arrangement::class);
    }

    public function getMainImageUrlAttribute(): ?string
    {
        return $this->main_image ? Storage::disk('public')->url($this->main_image) : null;
    }

    public function getGalleryMediaAttribute(): array
    {
        return collect($this->gallery ?? [])->map(fn (array $media): array => [
            ...$media, 'url' => Storage::disk('public')->url($media['path']),
        ])->all();
    }
}
