<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_taxonomy_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 20);
            $table->string('name', 100);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['type', 'name']);
        });

        // Keep the existing name arrays intact for public API consumers.
        DB::table('arrangement_website_contents')->orderBy('id')->chunk(100, function ($contents) {
            foreach ($contents as $content) {
                foreach (['categories', 'tags'] as $type) {
                    foreach (json_decode($content->{$type} ?? '[]', true) ?? [] as $name) {
                        DB::table('website_taxonomy_terms')->insertOrIgnore([
                            'id' => (string) Str::uuid(), 'type' => $type, 'name' => $name,
                            'created_by' => $content->created_by, 'updated_by' => $content->updated_by,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_taxonomy_terms');
    }
};
