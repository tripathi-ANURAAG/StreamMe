<?php

namespace Tests\Feature;

use App\Models\Playlist;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    public function test_guests_cannot_change_members_only_data(): void
    {
        $video = $this->video($this->creator('creator'));
        $watch = "/watch/$video->public_id";
        foreach (['/studio', '/settings/channel', '/upload', '/history', '/liked', '/subscriptions', '/playlists'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
        $this->postJson('/upload')->assertUnauthorized();
        $this->putJson('/channel/creator/subscribe')->assertUnauthorized();
        $this->putJson("$watch/reaction", ['is_like' => true])->assertUnauthorized();
        $this->postJson("$watch/comments", ['body' => 'Hello'])->assertUnauthorized();
        $this->postJson("$watch/playlists", ['title' => 'Music', 'saved' => true])->assertUnauthorized();
        $this->deleteJson('/history')->assertUnauthorized();
    }

    public function test_reactions_are_idempotent_and_change_the_liked_feed(): void
    {
        $video = $this->video($this->creator('creator'));
        $path = "/watch/$video->public_id/reaction";
        $this->actingAs($this->creator('listener'));
        $this->putJson($path, ['is_like' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('is_like');
        foreach ([true, true, false, false] as $positive) {
            $this->putJson($path, ['is_like' => $positive])->assertOk()->assertExactJson([
                'reaction' => $positive, 'likes' => (int) $positive, 'dislikes' => (int) ! $positive,
            ]);
            $this->assertDatabaseCount('likes', 1);
            $feed = $this->get('/liked')->assertOk();
            $positive ? $feed->assertSee($video->title) : $feed->assertDontSee($video->title);
        }
        $this->deleteJson($path)->assertExactJson(['likes' => 0, 'dislikes' => 0, 'reaction' => null]);
        $this->assertDatabaseCount('likes', 0);
    }

    public function test_subscriptions_show_only_public_uploads_from_followed_channels_in_order(): void
    {
        $owner = $this->creator('band');
        $viewer = $this->creator('listener');
        $this->video($owner, ['title' => 'Opening act']);
        $this->video($owner, ['title' => 'Encore', 'published_at' => now()->subHour()]);
        $this->video($owner, ['title' => 'Rehearsal', 'visibility' => 'unlisted']);
        $this->video($viewer, ['title' => 'My reaction']);
        $this->actingAs($owner)->putJson('/channel/band/subscribe')->assertForbidden();
        $this->actingAs($viewer);
        foreach (['band', '@BAND'] as $handle) {
            $this->putJson("/channel/$handle/subscribe")->assertOk()->assertExactJson(['subscribed' => true, 'count' => 1]);
        }
        $this->get('/subscriptions')->assertOk()->assertSeeInOrder(['Encore', 'Opening act'])
            ->assertDontSee('Rehearsal')->assertDontSee('My reaction');
        $this->deleteJson('/channel/band/subscribe')->assertExactJson(['subscribed' => false, 'count' => 0]);
        $this->get('/subscriptions')->assertDontSee('Opening act');
    }

    public function test_comment_threads_reject_invalid_replies_and_preserve_other_authors_work(): void
    {
        $owner = $this->creator('band');
        $viewer = $this->creator('listener');
        $video = $this->video($owner);
        $other = $this->video($owner);
        $path = "/watch/$video->public_id/comments";
        $this->actingAs($viewer)->post($path, ['body' => 'Great performance', 'user_id' => $owner->id])
            ->assertRedirect("/watch/$video->public_id#comments");
        $root = $video->comments()->sole();
        $this->assertSame($viewer->id, $root->user_id);
        $this->actingAs($owner)->delete("$path/$root->id")->assertForbidden();
        $reply = ['body' => 'Thanks for listening', 'parent_id' => $root->id];
        $this->postJson("/watch/$other->public_id/comments", $reply)->assertJsonValidationErrors('parent_id');
        $this->post($path, $reply)->assertRedirect();
        $child = $root->replies()->sole();
        $this->postJson($path, ['body' => 'Nested', 'parent_id' => $child->id])->assertJsonValidationErrors('parent_id');
        foreach (['  ', str_repeat('a', 2001)] as $body) {
            $this->postJson($path, compact('body'))->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->actingAs($viewer)->delete("/watch/$other->public_id/comments/$root->id")->assertNotFound();
        $this->delete("$path/$root->id")->assertRedirect();
        $this->assertSoftDeleted($root);
        $this->get("/watch/$video->public_id?comments=popular")->assertOk()
            ->assertDontSee('Great performance')->assertSee('Thanks for listening');
        $this->postJson($path, $reply)->assertJsonValidationErrors('parent_id');
        $this->actingAs($owner)->delete("$path/$child->id")->assertRedirect();
        $this->assertSoftDeleted($child);
        $this->get("/watch/$video->public_id")->assertDontSee('Thanks for listening');
    }

    public function test_playlist_creation_order_duplicates_removal_and_visibility(): void
    {
        $band = $this->creator('band');
        $listener = $this->creator('listener');
        $first = $this->video($band, ['title' => 'First track']);
        $second = $this->video($band, ['title' => 'Second track']);
        $path = "/watch/$first->public_id/playlists";
        $this->actingAs($listener)->postJson($path, ['saved' => true])->assertUnprocessable();
        $id = $this->postJson($path, ['title' => 'Set list', 'saved' => true])->assertOk()->json('id');
        $url = "/playlists/$id";
        $add = ['playlist_id' => $id, 'saved' => true];
        $this->postJson($path, $add)->assertOk();
        $this->postJson("/watch/$second->public_id/playlists", $add)->assertOk();
        $this->assertDatabaseCount('playlist_video', 2);
        $this->get('/playlists')->assertSee('Set list');
        $this->get($url)->assertOk()->assertSeeInOrder(['First track', 'Second track']);
        $remove = ['playlist_id' => $id, 'saved' => false];
        $this->actingAs($band)->get($url)->assertNotFound();
        $this->postJson($path, $remove)->assertNotFound();
        Playlist::findOrFail($id)->update(['visibility' => 'public']);
        $second->update(['visibility' => 'private']);
        $this->get($url)->assertOk()->assertSee('First track')->assertDontSee('Second track');
        $this->actingAs($listener)->postJson($path, $remove)->assertOk()->assertJsonPath('saved', false);
        $this->assertDatabaseMissing('playlist_video', ['video_id' => $first->id, 'playlist_id' => $id]);
    }
}
