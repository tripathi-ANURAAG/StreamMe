<?php

namespace Tests\Feature;

use App\Models\Video;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VideoTest extends TestCase
{
    public function test_temporary_upload_loss_preserves_metadata_without_a_broken_player(): void
    {
        config(['media.ephemeral' => true]);
        $disk = Storage::fake('public');
        $owner = $this->creator('artist');
        $video = $this->video($owner, ['thumbnail_path' => 'thumbnails/example.jpg']);
        $this->actingAs($owner)->get('/upload')->assertOk()->assertSee('Storage is temporary');
        $this->get("/watch/$video->public_id")->assertOk()->assertSee($video->title)
            ->assertSee('no longer available')->assertDontSee('data-play=', false)->assertDontSee('id="download"', false);
        $this->assertSame(asset('storage/poster.svg'), $video->thumbnailUrl());
        $disk->put($video->video_path, 'restored');
        $this->get("/watch/$video->public_id")->assertOk()->assertSee('data-play=', false)
            ->assertSee('id="download"', false)->assertDontSee('no longer available');
    }

    public static function uploadCases(): array
    {
        return [
            'MP4 and custom thumbnail' => ['mp4', true, 'video/mp4', 31],
            'MOV converted to MP4' => ['mov', false, 'video/mp4', 1],
            'WebM and generated poster' => ['webm', false, 'video/webm', 1],
        ];
    }

    #[DataProvider('uploadCases')]
    public function test_upload_processes_real_media_and_returns_a_seekable_stream(
        string $extension, bool $custom, string $mime, int $duration
    ): void
    {
        $disk = Storage::fake('public');
        $owner = $this->creator('owner');
        $follower = $this->creator('fan');
        $follower->subscriptions()->create(['channel_id' => $owner->channel_id]);

        $source = __DIR__."/../Fixtures/earth.$extension";
        $data = [
            'title' => 'Night over Earth', 'description' => 'An orbital time lapse', 'category' => 'music',
            'visibility' => 'public', 'tags' => 'earth, night, earth', 'user_id' => $follower->id,
            'video' => new UploadedFile($source, "orbit.$extension", test: true),
        ];
        if ($custom) {
            $data['thumbnail'] = $this->picture();
        }

        $response = $this->actingAs($owner)->post('/upload', $data, ['Accept' => 'application/json'])->assertCreated();
        $video = Video::sole();
        $this->assertSame(0, $video->views);
        $this->assertSame(0, $video->likes()->count());
        $this->assertTrue($video->created_at->isToday());
        $this->assertTrue($video->created_at->equalTo($video->published_at));
        $response->assertJsonPath('url', route('watch', $video->public_id));
        $this->assertSame($owner->id, $video->user_id);
        $this->assertSame($owner->channel_id, $video->channel_id);
        $this->assertSame(['earth', 'night'], $video->tags);
        $this->assertSame($duration, $video->duration);
        $this->assertSame('ready', $video->status);
        $this->assertSame($video->video_path, $video->renditions()->sole()->path);
        $this->assertStringStartsWith('videos/', $video->video_path);
        $this->assertStringStartsWith('thumbnails/', $video->thumbnail_path);
        $disk->assertExists([$video->video_path, $video->thumbnail_path]);
        $this->assertSame($custom, $disk->get($video->thumbnail_path) === file_get_contents($this->picture()->getPathname()));
        $this->assertDatabaseHas('notifications', ['user_id' => $follower->id, 'video_id' => $video->id]);

        $this->actingAs($follower)->get("/watch/$video->public_id")->assertOk()
            ->assertSee($video->title)->assertSee('Just now')->assertSee($video->thumbnailUrl(), false);
        $this->get("/video-media/$video->public_id/thumbnail")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/video-media/$video->public_id/video", ['Range' => 'bytes=1024-2047'])
            ->assertStatus(206)->assertHeader('Content-Type', $mime)->assertHeader('Content-Length', '1024')
            ->assertHeader('Content-Range', 'bytes 1024-2047/'.$disk->size($video->video_path));
        $this->assertSame(0, $video->fresh()->views);
    }

    public function test_invalid_media_and_oversized_requests_leave_no_files_or_rows(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs($this->creator('owner'));
        $this->postJson('/upload', [
            'channel_id' => 999, 'visibility' => 'draft', 'category' => 'invalid',
            'video' => UploadedFile::fake()->createWithContent('fake.mp4', 'invalid'),
            'thumbnail' => UploadedFile::fake()->createWithContent('fake.png', 'invalid'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['title', 'visibility', 'category', 'video', 'thumbnail', 'channel_id']);

        config(['media.video_mb' => 1]);
        $this->postJson('/upload', [
            'title' => 'Clip', 'category' => 'music', 'visibility' => 'private',
            'video' => UploadedFile::fake()->create('big.mp4', 1025, 'video/mp4'),
        ])->assertUnprocessable()->assertJsonValidationErrors('video')->assertSee('1 MB');
        if (ini_parse_quantity(ini_get('post_max_size')) > 0) {
            $this->withServerVariables(['CONTENT_LENGTH' => PHP_INT_MAX])->postJson('/upload')
                ->assertStatus(413)->assertSee('too large');
        }
        $this->assertDatabaseCount('videos', 0);
        $this->assertSame([], $disk->allFiles());
    }

    public function test_one_view_per_session_and_watch_history_can_be_cleared_independently(): void
    {
        $owner = $this->creator('piano');
        $viewer = $this->creator('alice');
        $video = $this->video($owner);
        $watch = "/watch/$video->public_id";
        $this->actingAs($viewer)->get($watch)->assertOk();
        $this->assertDatabaseCount('video_views', 0);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post("$watch/play")->assertNoContent()->assertHeader('X-Video-Views', '1');
        $this->get($watch)->assertOk();
        $this->post("$watch/play")->assertNoContent()->assertHeader('X-Video-Views', '1');
        $this->travel(5)->seconds();
        $this->post("$watch/progress", ['seconds' => 20, 'position' => 9])->assertNoContent();
        $this->assertEqualsWithDelta(5, $video->viewEvents()->sole()->watched_seconds, 1);
        $this->assertSame(9, $viewer->watchHistories()->sole()->position_seconds);
        $this->get('/history')->assertOk()->assertSee($video->title);
        $this->delete('/history')->assertRedirect('/history');
        $this->assertDatabaseCount('watch_histories', 0);
        $this->assertSame(1, $video->fresh()->views);

        $this->post('/logout')->assertRedirect();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->postJson("$watch/play")->assertUnauthorized();
        $this->actingAs($owner)->post("$watch/play")->assertNoContent();
        $this->assertSame(2, $video->fresh()->views);
        $this->assertDatabaseMissing('watch_histories', ['user_id' => $viewer->id]);
    }

    public function test_only_owners_can_manage_or_stream_a_private_video(): void
    {
        $owner = $this->creator('piano');
        $video = $this->video($owner, ['visibility' => 'private', 'published_at' => null]);
        $watch = "/watch/$video->public_id";
        $studio = "/studio/videos/$video->id";
        $this->get($watch)->assertRedirect('/login');
        $this->get("/video-media/$video->public_id/video")->assertRedirect('/login');
        $this->actingAs($this->creator('alice'))->get("/video-media/$video->public_id/thumbnail")->assertForbidden();
        $this->postJson("$watch/play")->assertForbidden();
        $this->putJson("$watch/reaction", ['is_like' => true])->assertForbidden();
        $this->get("$studio/edit")->assertForbidden();
        $this->patch($studio, ['title' => 'Changed'])->assertForbidden();
        $this->delete($studio)->assertForbidden();
        $this->actingAs($owner)->get($watch)->assertOk();
        $this->get($studio)->assertOk();
        $this->patch($studio, ['title' => 'Published', 'visibility' => 'public'])->assertRedirect('/studio');
        $this->get('/')->assertSee('Published');
        $this->delete($studio)->assertRedirect('/studio');
        $this->assertSoftDeleted($video);
        $this->get($watch)->assertNotFound();
    }
}
