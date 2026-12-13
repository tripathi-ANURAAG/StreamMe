<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable();
            $table->string('body', 2000);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['video_id', 'id']);
            $table->foreign(['video_id', 'parent_id'])->references(['video_id', 'id'])
                ->on('comments')->cascadeOnDelete();
            $table->index(['video_id', 'parent_id', 'created_at']);
        });

        Schema::create('likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('likeable_type', ['video', 'comment']);
            $table->unsignedBigInteger('likeable_id');
            $table->boolean('is_like')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'likeable_type', 'likeable_id']);
            $table->index(['likeable_type', 'likeable_id', 'is_like']);

            // Keep polymorphic targets valid even on bulk and cascading deletes.
            foreach (['video', 'comment'] as $type) {
                $table->foreignId($type.'_target')->nullable()
                    ->storedAs("CASE WHEN likeable_type = '$type' THEN likeable_id END")
                    ->constrained($type.'s')->cascadeOnDelete();
            }
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['subscriber_id', 'channel_id']);
            $table->index(['channel_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('likes');
        Schema::dropIfExists('comments');
    }
};
