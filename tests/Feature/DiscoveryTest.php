<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    public function test_fresh_install_starts_without_sample_content_or_activity(): void
    {
        $this->seed();
        $this->assertDatabaseCount('categories', 12);
        foreach (['users', 'channels', 'videos', 'video_views', 'likes', 'subscriptions', 'comments', 'search_histories'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->actingAs($this->creator('viewer'))->get('/')->assertOk()->assertSee('No videos yet')->assertSee('entry-splash');
    }

    public function test_search_accepts_filenames_partial_words_categories_and_account_fields(): void
    {
        $creator = $this->creator('director');
        $this->actingAs($creator);
        $creator->update(['handle' => 'filmer', 'channel_name' => 'Night Stages']);
        $title = 'Silver_Lantern_-_Official_TRAILER';
        $this->video($creator, ['title' => $title, 'category' => 'gaming', 'description' => 'Première']);
        $this->video($this->creator('unrelated'));
        foreach ([$title, $title.'.mp4', '  sILVer   Lant  ', 'Silver Lantern Official Trailer', 'GAMin', '@FILMER', 'night stages', 'PREMIÈRE'] as $term) {
            $this->get('/search?'.http_build_query(['q' => $term]))->assertOk()
                ->assertViewHas('videos', fn ($videos) => $videos->pluck('title')->all() === [$title]);
        }
    }

    public function test_search_history_is_recent_unique_removable_and_private_to_the_account(): void
    {
        $url = '/search/history';
        $this->postJson($url, ['q' => 'Music'])->assertUnauthorized();
        $user = $this->creator('fan');
        $this->actingAs($user)->postJson($url, ['q' => '  '])->assertUnprocessable();
        foreach (range(1, 11) as $n) {
            $this->postJson($url, ['q' => "Track $n"])->assertOk();
        }
        $this->postJson($url, ['q' => ' TRACK   2 '])->assertJsonCount(10)->assertJsonPath('0', 'TRACK 2');
        $this->assertDatabaseMissing('search_histories', ['query' => 'Track 1']);
        $this->get('/')->assertSee('TRACK 2');
        $this->actingAs($this->creator('other'))->get('/')->assertDontSee('TRACK 2');
        $this->deleteJson($url, ['q' => 'track 2'])->assertExactJson([]);
        $this->assertDatabaseCount('search_histories', 10);
        $this->actingAs($user)->deleteJson($url, ['q' => 'track 2'])->assertJsonCount(9);
        $this->assertDatabaseMissing('search_histories', ['query' => 'TRACK 2']);
    }

    public function test_download_checks_enforce_visibility_and_do_not_record_views(): void
    {
        $owner = $this->creator('director');
        $public = $this->video($owner);
        $private = $this->video($owner, ['visibility' => 'private']);
        $url = '/downloads/status?'.http_build_query(['ids' => [$public->public_id, $private->public_id]]);
        $this->get('/downloads')->assertRedirect('/login');
        $this->getJson($url)->assertUnauthorized();
        $this->get('/downloads/offline')->assertOk()->assertDontSee($public->title);
        $viewer = $this->creator('viewer');
        $this->actingAs($viewer)->getJson($url)
            ->assertExactJson(['available' => [$public->public_id], 'account' => $viewer->browserKey()]);
        $public->delete();
        $this->getJson($url)->assertJsonCount(0, 'available');
        $this->actingAs($owner)->getJson($url)->assertJsonPath('available', [$private->public_id]);
        $this->assertDatabaseCount('video_views', 0);
    }

    public function test_search_matches_titles_descriptions_channel_names_and_handles(): void
    {
        $creator = $this->creator('loop');
        $this->actingAs($creator);
        $creator->activeChannel->update(['name' => 'Moonlit Sessions']);
        $this->video($creator, ['title' => 'Acoustic sunrise', 'description' => 'Fingerstyle guitar']);
        $this->video($creator, ['title' => 'Arcade hits', 'category' => 'gaming']);
        $this->video($this->creator('unrelated'), ['title' => 'Unrelated record']);
        foreach (['ACOUSTIC', 'fingerstyle', 'Moonlit Sessions', '@loop'] as $term) {
            $this->get('/search?'.http_build_query(['q' => $term]))->assertOk()
                ->assertSee('Acoustic sunrise')->assertDontSee('Unrelated record');
        }
        $this->get('/search?q=Moonlit&category=gaming')->assertOk()->assertSee('Arcade hits')->assertDontSee('Acoustic sunrise');
        $this->get('/search?q=nonexistent')->assertOk()->assertSee('No matching videos');
        $this->getJson('/search?q[]=invalid')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_private_unlisted_scheduled_and_unready_videos_are_excluded_from_discovery(): void
    {
        $creator = $this->creator('sun');
        $this->actingAs($this->creator('viewer'));
        $public = $this->video($creator, ['title' => 'Open session']);
        $unlisted = $this->video($creator, ['visibility' => 'unlisted', 'title' => 'Link only']);
        $this->video($creator, ['visibility' => 'private', 'title' => 'Owner only']);
        $this->video($creator, ['published_at' => now()->addDay(), 'title' => 'Coming tomorrow']);
        $this->video($creator, ['status' => 'processing', 'title' => 'Still processing']);
        foreach (['/', '/search?q=sun', '/channel/sun', "/watch/$public->public_id"] as $url) {
            $this->get($url)->assertOk()->assertSee('Open session')
                ->assertDontSee('Owner only')->assertDontSee('Link only')
                ->assertDontSee('Coming tomorrow')->assertDontSee('Still processing');
        }
        $this->get("/watch/$unlisted->public_id")->assertOk()->assertSee('Link only');
    }

    public function test_pagination_keeps_search_terms_and_category_filters(): void
    {
        $creator = $this->creator('band');
        $this->actingAs($creator);
        foreach (range(1, 13) as $index) {
            $this->video($creator, ['title' => "Episode #$index", 'published_at' => now()->subDays($index)]);
        }
        $url = '/search?q=Episode&category=music';
        $this->get($url)->assertOk()->assertViewHas('videos', fn ($videos) => $videos->count() === 12
            && str_contains($videos->nextPageUrl(), 'q=Episode&category=music&page=2'))
            ->assertDontSee('Episode #13');
        $this->get($url.'&page=2')->assertOk()->assertSee('Episode #13')->assertDontSee('Episode #12');
    }

    public function test_feed_and_watch_queries_do_not_grow_with_videos_channels_or_replies(): void
    {
        $viewer = $this->creator('fan');
        $video = $this->video($this->creator('host'));
        $list = $viewer->playlists()->create(['title' => 'Shows', 'channel_id' => $viewer->channel_id]);
        $add = function ($index) use ($viewer, $video, $list) {
            $artist = $this->creator("artist$index");
            $clip = $this->video($artist, ['title' => "Concert $index"]);
            $viewer->subscriptions()->create(['channel_id' => $artist->channel_id]);
            $viewer->watchHistories()->create(['video_id' => $clip->id, 'watched_at' => now()]);
            $clip->likes()->create(['user_id' => $viewer->id, 'is_like' => true]);
            $list->videos()->attach($clip, ['position' => $index]);
            $root = $video->comments()->create(['user_id' => $artist->id, 'body' => "Track $index"]);
            $video->comments()->create(['user_id' => $viewer->id, 'body' => "Reply $index", 'parent_id' => $root->id]);
        };
        $paths = ['/', '/search?q=Concert', '/subscriptions', '/history', '/liked', '/playlists',
            "/playlists/$list->id", "/watch/$video->public_id?comments=popular"];
        $add(1);
        $add(2);
        Model::preventLazyLoading();
        try {
            foreach ($paths as $url) {
                $before[$url] = $this->queryCount($viewer, $url);
            }
            foreach (range(3, 8) as $index) {
                $add($index);
            }
            foreach ($paths as $url) {
                $this->assertSame($before[$url], $this->queryCount($viewer, $url), "Query count changed for $url");
            }
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    private function queryCount(User $viewer, string $url): int
    {
        $this->actingAs($viewer->fresh());
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }
}
