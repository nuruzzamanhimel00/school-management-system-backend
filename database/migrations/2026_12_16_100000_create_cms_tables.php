<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Page & Nav CMS: fixed public pages, their editable contents and the fixed menu items (docs/api-spec.md §3F.11). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 60)->unique();
            // Route after the locale segment; empty for the home page.
            $table->string('path', 120)->default('');
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            $table->string('meta_title', 160)->nullable();
            $table->string('meta_title_bn', 160)->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->string('meta_description_bn', 300)->nullable();
            // Key of a built-in frontend picture, used while no banner is uploaded.
            $table->string('default_banner', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_locked')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('cms_page_contents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cms_page_id')->constrained('cms_pages')->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('type', 20);
            $table->string('group', 100);
            $table->string('label', 150);
            // Plain text; an empty value means "use the frontend default".
            $table->text('value')->nullable();
            $table->text('value_bn')->nullable();
            $table->string('default_image', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['cms_page_id', 'key']);
        });

        Schema::create('cms_menu_items', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 120)->unique();
            $table->string('location', 20);
            $table->foreignId('parent_id')->nullable()->constrained('cms_menu_items')->cascadeOnDelete();
            $table->string('label', 150);
            $table->string('label_bn', 150)->nullable();
            // Relative to the locale; "" is the home page, null a group heading.
            $table->string('path', 120)->nullable();
            // The item disappears from the public menu while this page is hidden.
            $table->string('page_slug', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['location', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_menu_items');
        Schema::dropIfExists('cms_page_contents');
        Schema::dropIfExists('cms_pages');
    }
};
