<?php

namespace App\Services;

use App\Models\ArrangementWebsiteContent;
use App\Models\WebsiteTaxonomyTerm;

class WebsiteTaxonomy
{
    /** Return registry terms together with names saved through existing integrations. */
    public function options(string $field): array
    {
        $this->assertField($field);

        return WebsiteTaxonomyTerm::query()->where('type', $field)->pluck('name')
            ->merge(ArrangementWebsiteContent::query()->pluck($field)->flatten())
            ->filter()->unique()->sort()->values()->all();
    }

    /** Preserve inline taxonomy creation while making those names independently manageable. */
    public function register(array $categories, array $tags, string|int|null $userId = null): void
    {
        foreach (['categories' => $categories, 'tags' => $tags] as $type => $names) {
            foreach ($names as $name) {
                $term = WebsiteTaxonomyTerm::withTrashed()->firstOrCreate(
                    ['type' => $type, 'name' => $name],
                    ['created_by' => $userId, 'updated_by' => $userId],
                );
                if ($term->trashed()) {
                    $term->updated_by = $userId;
                    $term->restore();
                }
            }
        }
    }

    public function assertField(string $field): void
    {
        abort_unless(in_array($field, ['categories', 'tags'], true), 404);
    }
}
