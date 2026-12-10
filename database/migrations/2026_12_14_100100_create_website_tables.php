<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B7 — website content, admission circulars and contact messages (spec §15). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_sections', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            // Plain text; the frontend escapes it.
            $table->text('content');
            $table->text('content_bn')->nullable();
            $table->string('image_path')->nullable();
            $table->string('meta_title', 160)->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('news_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            $table->string('slug', 220)->unique();
            $table->longText('body');
            $table->longText('body_bn')->nullable();
            $table->string('image_path')->nullable();
            $table->string('meta_title', 160)->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_published', 'published_at']);
        });

        Schema::create('gallery_albums', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            $table->boolean('is_published')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'sort_order']);
        });

        Schema::create('gallery_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gallery_album_id')->constrained('gallery_albums')->cascadeOnDelete();
            $table->string('path');
            $table->string('caption', 200)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('admission_circulars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            $table->text('description');
            $table->text('description_bn')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'end_date']);
        });

        Schema::create('admission_circular_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_circular_id')->constrained('admission_circulars')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->unsignedInteger('seats')->nullable();

            $table->unique(['admission_circular_id', 'school_class_id'], 'admission_circular_class_unique');
        });

        Schema::create('contact_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('subject', 200);
            $table->text('message');
            $table->string('status', 10)->default('new');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('admission_circular_classes');
        Schema::dropIfExists('admission_circulars');
        Schema::dropIfExists('gallery_photos');
        Schema::dropIfExists('gallery_albums');
        Schema::dropIfExists('news_posts');
        Schema::dropIfExists('website_sections');
    }
};
