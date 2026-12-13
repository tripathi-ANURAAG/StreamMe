<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('slug', 64)->unique();
        });

        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->foreign(['user_id', 'channel_id'])->references(['user_id', 'id'])
                ->on('channels')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('video_path', 512);
            $table->string('thumbnail_path', 512)->nullable();
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedBigInteger('views')->default(0);
            $table->enum('visibility', ['private', 'unlisted', 'public'])->default('private');
            $table->string('category', 64);
            $table->foreign('category')->references('slug')->on('categories')->restrictOnDelete();
            $table->json('tags')->nullable();
            $table->enum('status', ['processing', 'ready', 'failed'])->default('processing');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['visibility', 'status', 'published_at']);
            $table->index(['channel_id', 'created_at']);
            $table->index(['category', 'views']);
        });

        Schema::create('video_renditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('height');
            $table->string('path', 512);
            $table->enum('status', ['processing', 'ready', 'failed'])->default('processing');
            $table->timestamps();
            $table->unique(['video_id', 'height']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_renditions');
        Schema::dropIfExists('videos');
        Schema::dropIfExists('categories');
    }
};
