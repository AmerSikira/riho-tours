<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arrangement_website_contents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('arrangement_id')->unique()->constrained('arrangements')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('short_description')->nullable();
            $table->longText('long_description')->nullable();
            $table->json('itinerary')->nullable();
            $table->json('excluded_items')->nullable();
            $table->json('included_items')->nullable();
            $table->json('excursions')->nullable();
            $table->string('main_image')->nullable();
            $table->json('gallery')->nullable();
            $table->json('categories')->nullable();
            $table->json('tags')->nullable();
            $table->string('status')->default('draft')->index();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arrangement_website_contents');
    }
};
