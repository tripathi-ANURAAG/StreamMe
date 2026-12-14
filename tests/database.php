<?php

// Create temporary data inside a rolled-back transaction on local or testing databases.
use App\Models\Comment;
use App\Models\Like;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $valid, string $message): void
{
    if (! $valid) {
        throw new RuntimeException($message);
    }
}

function rejects(callable $operation, string $label): void
{
    try {
        // PostgreSQL needs a savepoint to continue after an expected constraint violation.
        DB::transaction($operation);
    } catch (QueryException $e) {
        check(str_starts_with((string) ($e->errorInfo[0] ?? $e->getCode()), '23'), $e->getMessage());
        return;
    }
    throw new RuntimeException("Missing database constraint: $label");
}

check($app->environment('local', 'testing'), 'Run only against the seeded development database.');
DB::beginTransaction();
try {
    check(DB::table('countries')->count() >= 195 && DB::table('categories')->where('slug', 'music')->exists(), 'Reference data');
    $before = DB::table('users')->count();
    $makeUser = function (string $handle): User {
        $user = User::create(['email' => $handle.'@example.test', 'name' => $handle, 'password' => 'Example-test-123!']);
        $user->selectChannel($user->channels()->create(['name' => $handle, 'handle' => $handle, 'slug' => $handle]));

        return $user;
    };
    $user = $makeUser('test-'.bin2hex(random_bytes(6)));
    $viewer = $makeUser('test-'.bin2hex(random_bytes(6)));
    $user->channels()->create(['name' => 'Second', 'handle' => $user->name.'-2', 'slug' => $user->name.'-2']);
    check(Hash::check('Example-test-123!', $user->password), 'Password hashing');
    check(! array_key_exists('password', $user->toArray()), 'Password leaked');
    check($user->channels->count() === 2 && $user->activeChannel->user->is($user), 'Active channel');
    $original = $user->activeChannel;
    $user->selectChannel($user->channels->first(fn ($channel) => ! $channel->is($original)));
    check(! $user->fresh()->activeChannel->is($original), 'Switch persisted');
    $user->selectChannel($original);
    $reset = $user->passwordResetCode()->create(['code_hash' => hash('sha256', 'test'), 'expires_at' => now()->addMinutes(5)]);
    $reset->update(['code_hash' => null, 'grant_hash' => hash('sha256', 'grant')]);
    check($reset->fresh()->expires_at->isFuture() && ! isset($reset->toArray()['grant_hash']), 'Reset grant');
    $list = $user->playlists()->create(['channel_id' => $original->id, 'title' => 'Test list']);
    foreach ([1,2] as $position) {
        $item = $user->videos()->create(['channel_id' => $original->id, 'category' => 'music',
            'video_path' => 'videos/test.mp4', 'title' => 'Clip '.$position]);
        $item->renditions()->create(['height' => 720, 'path' => $item->video_path, 'status' => 'ready']);
        $list->videos()->attach($item, ['position' => $position]);
        check($item->fresh()->views === 0 && ! $item->likes()->exists(), 'Genuine starting counts');
    }
    [$video, $other] = $list->videos->all();
    check($list->videos->pluck('pivot.position')->all() === [1, 2], 'Playlist order');
    check($video->playlists->contains($list), 'Inverse playlist');
    $sub = $viewer->subscriptions()->create(['channel_id' => $original->id]);
    check($sub->subscriber->subscribedChannels->contains($original), 'Subscribed channels');
    check($sub->channel->subscribers->contains($viewer), 'Channel subscribers');
    $viewer->watchHistories()->create(['video_id' => $video->id, 'watched_at' => now()]);
    check($viewer->watchedVideos->isNotEmpty() && $viewer->watchHistories->first()->watched_at instanceof DateTimeInterface, 'History');
    $root = $video->comments()->create(['user_id' => $viewer->id, 'body' => 'Question']);
    $root->replies()->create(['video_id' => $video->id, 'user_id' => $user->id, 'body' => 'Answer']);
    $root->likes()->create(['user_id' => $user->id, 'is_like' => true]);
    $video->likes()->create(['user_id' => $viewer->id, 'is_like' => true]);
    check($root->replies->first()->parent->is($root), 'Reply parent');
    check($root->likes->first()->likeable->is($root), 'Comment morph');
    $like = $video->likes->first();
    check($like->likeable->is($video) && is_bool($like->is_like), 'Video morph');
    $like->update(['is_like' => false]);
    check($like->fresh()->is_like === false, 'Dislike');
    $foreign = $viewer->activeChannel;
    try {
        $video->user->selectChannel($foreign);
        throw new RuntimeException('Foreign active channel allowed');
    } catch (InvalidArgumentException) {
        check($video->user->fresh()->channel_id !== $foreign->id, 'Cannot select another account’s channel');
    }
    rejects(fn () => DB::table('videos')->where('id', $video->id)->update(['channel_id' => $foreign->id]), 'channel owner');
    rejects(fn () => $sub->replicate()->save(), 'duplicate subscription');
    rejects(fn () => $like->replicate(['video_target', 'comment_target'])->save(), 'duplicate reaction');
    rejects(fn () => $list->videos()->attach($list->videos->first()->id), 'duplicate playlist video');
    rejects(fn () => DB::table('comments')->insert([
        'video_id' => $other->id, 'user_id' => $user->id, 'parent_id' => $root->id, 'body' => 'Invalid reply',
    ]), 'cross-video reply');
    rejects(fn () => Like::create([
        'user_id' => $user->id, 'likeable_type' => 'comment', 'likeable_id' => 999999, 'is_like' => true,
    ]), 'missing polymorphic target');

    $video->forceDelete();
    check(! Comment::withTrashed()->where('video_id', $video->id)->exists(), 'Comment cascade');
    check(! Like::whereKey([$like->id, $root->likes->first()->id])->exists(), 'Reaction cascade');
    check(! DB::table('playlist_video')->where('video_id', $video->id)->exists(), 'Playlist cascade');
    $user->activeChannel->forceDelete();
    check($user->fresh()->channel_id === null, 'Deleted active channel');
    if (DB::getDriverName() === 'sqlite') {
        check(DB::select('PRAGMA foreign_key_check') === [], 'SQLite foreign key errors');
    }
} finally {
    DB::rollBack();
}

check(DB::table('users')->count() === $before, 'Rollback');
echo 'PASS '.DB::getDriverName()." reference data, zero counts, relationships, casts, uniqueness, foreign keys and cascades.\n";
