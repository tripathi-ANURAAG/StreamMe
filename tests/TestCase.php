<?php

namespace Tests;

use App\Models\Category;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Http\UploadedFile;

abstract class TestCase extends LaravelTestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \LogicException('Feature tests require an isolated in-memory SQLite database.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Category::create(['name' => 'Music', 'slug' => 'music']);
        Category::create(['name' => 'Gaming', 'slug' => 'gaming']);
    }

    protected function creator(string $handle): User
    {
        $user = User::create([
            'name' => ucfirst($handle), 'handle' => $handle, 'channel_name' => ucfirst($handle).' Studio',
            'email' => $handle.'@example.test', 'password' => 'TestPassword1!',
        ]);
        $user->markEmailAsVerified();
        $user->selectChannel($user->channels()->create([
            'name' => $user->channel_name, 'handle' => $handle, 'slug' => $handle,
        ]));

        return $user;
    }

    protected function video(User $owner, array $attributes = []): Video
    {
        return $owner->videos()->create($attributes + [
            'channel_id' => $owner->channel_id, 'title' => 'Keyboard session', 'category' => 'music',
            'video_path' => 'videos/keyboard.mp4', 'duration' => 31, 'visibility' => 'public',
            'status' => 'ready', 'published_at' => now()->subDay(),
        ]);
    }

    protected function picture(): UploadedFile
    {
        return new UploadedFile(__DIR__.'/Fixtures/poster.jpg', 'test.jpg', test: true);
    }
}
