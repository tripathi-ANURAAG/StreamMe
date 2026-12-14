<?php

// Exercise the web routes against an isolated, in-memory schema.
use App\Models\Category;
use App\Models\User;
use App\Models\Video;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Request::create('/'));
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->instance('env', 'testing');
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => ':memory:',
    'session.driver' => 'array',
    'cache.default' => 'array',
    'app.debug' => true,
    'mail.default' => 'array',
    'services.brevo.key' => null,
    'media.ephemeral' => false,
    'mail.from.address' => 'streamme@example.test',
    'mail.mailers.array' => ['transport' => 'array'],
]);
DB::purge('sqlite');
if (DB::connection()->getDatabaseName() !== ':memory:' || Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Could not initialize isolated test schema.');
}

function verify(bool $result, string $label): void
{
    if (! $result) {
        throw new RuntimeException($label);
    }
}

function web(string $method, string $path, int $status, array $input = [], array $files = []): string
{
    global $kernel;
    static $cookies = [];
    $request = Request::create($path, $method, $input, cookies: $cookies, files: $files, server: ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    $kernel->terminate($request, $response);
    verify($response->getStatusCode() === $status, "$method $path returned ".$response->getStatusCode()
        ." instead of $status. ".substr($response->getContent(), 0, 280));

    return $response->getContent();
}

function registerCreator(string $name): User
{
    web('POST', '/register', 302, [
        'name' => $name, 'handle' => '@'.$name, 'channel_name' => $name.' Channel',
        'terms' => '1',
        'email' => $name.'@example.test', 'password' => 'Testing123!', 'password_confirmation' => 'Testing123!',
    ]);

    verify(Auth::guest(), 'Signup must wait for a code');
    web('POST', '/verify-otp', 302, ['code' => latestCode()]);

    return Auth::user();
}

web('GET', '/studio', 401);
web('GET', '/upload', 401);
foreach (['/history', '/subscriptions', '/liked', '/playlists', '/profile', '/channels', '/studio/analytics'] as $url) {
    web('GET', $url, 401);
}
$owner = registerCreator('Ada');
$channel = $owner->activeChannel;
verify($channel->handle === 'ada', 'Registration must select the new channel');
Category::create(['name' => 'Music', 'slug' => 'music']);
Category::create(['name' => 'Gaming', 'slug' => 'gaming']);
$video = $owner->videos()->create([
    'title' => 'Public clip', 'description' => 'Distinctive acoustic guitar', 'category' => 'music', 'video_path' => 'test.mp4',
    'duration' => 45,
    'visibility' => 'public', 'status' => 'ready', 'published_at' => now()->subDay(),
]);
$private = $owner->videos()->create([
    'title' => 'Private recording', 'category' => 'music', 'video_path' => 'test.mp4',
    'visibility' => 'private', 'status' => 'ready',
]);
$playlist = $owner->playlists()->create(['channel_id' => $channel->id, 'title' => 'Selected clips', 'visibility' => 'public']);
$playlist->videos()->attach([$video->id, $private->id]);
web('PATCH', '/settings/channel', 302, ['handle' => '@new_ada', 'channel_name' => 'Ada Music', 'bio' => 'Live recordings']);
verify($channel->fresh()->handle === 'new_ada' && $owner->fresh()->bio === 'Live recordings', 'Channel update');
web('PUT', '/channel/new_ada/subscribe', 403);
web('POST', '/logout', 302);

$viewer = registerCreator('Sam');
verify(str_contains(web('GET', '/', 200), 'Gaming'), 'All categories present even when empty');
verify(! str_contains(web('GET', '/?category=gaming', 200), 'Public clip'), 'Category filter');
foreach (['acoustic', 'Ada+Music', 'clip'] as $q) {
    verify(str_contains(web('GET', '/search?q='.$q, 200), 'Public clip'), "Search by $q");
}
verify(! str_contains(web('GET', '/search?q=Private', 200), 'Private recording'), 'Search visibility');
verify(! str_contains(web('GET', '/subscriptions', 200), 'Public clip'), 'Empty subscriptions');
web('PATCH', '/settings/channel', 422, ['handle' => 'new_ada', 'channel_name' => 'Taken']);
web('PUT', '/settings/channel/active', 404, ['channel_id' => $channel->id]);
$subscription = web('PUT', '/channel/new_ada/subscribe', 200);
verify(json_decode($subscription, true) === ['subscribed' => true, 'count' => 1], 'Live subscriber count');
web('PUT', '/channel/new_ada/subscribe', 200);
verify($channel->subscriptions()->count() === 1, 'Idempotent subscription');
$video->notifySubscribers();
$video->notifySubscribers();
verify($viewer->notifications()->count() === 1 && str_contains(web('GET', '/notifications', 200), 'Public clip'), 'Upload notification');
web('PATCH', '/notifications', 302);
verify($viewer->notifications()->first()->read_at !== null, 'Mark notifications read');
verify(str_contains(web('GET', '/subscriptions', 200), 'Public clip'), 'Following feed');
web('GET', '/studio/videos/'.$video->id, 403);
web('DELETE', '/channel/new_ada/subscribe', 200);
verify(! $channel->subscriptions()->exists(), 'Unsubscribe');
foreach (['videos', 'playlists'] as $tab) {
    $html = web('GET', '/channel/new_ada?tab='.$tab, 200);
    verify(str_contains($html, 'Public clip') && ! str_contains($html, 'Private recording'), "Visibility in $tab");
}
web('GET', '/watch/'.$private->public_id, 403);
web('GET', '/video-media/'.$private->public_id.'/video', 403);
$watch = '/watch/'.$video->public_id;
$html = web('GET', $watch, 200);
verify(str_contains($html, 'Up next') && ! str_contains($html, 'Private recording'), 'Up Next visibility');
web('POST', $watch.'/play', 204);
web('GET', $watch, 200);
web('POST', $watch.'/play', 204);
verify($video->fresh()->views === 1 && $video->viewEvents()->count() === 1
    && $viewer->watchHistories()->count() === 1, 'Repeated plays in the same session');
web('PUT', $watch.'/reaction', 200, ['is_like' => true]);
verify(str_contains(web('GET', '/liked', 200), 'Public clip'), 'Like added to feed');
web('DELETE', '/history', 302);
web('POST', $watch.'/progress', 204, ['seconds' => 12, 'position' => 25]);
verify($video->viewEvents()->first()->watched_seconds < 12, 'Watch time limited by elapsed time');
verify(! $viewer->watchHistories()->exists() && $video->fresh()->views === 1, 'Clear personal history independently');
web('PUT', $watch.'/reaction', 200, ['is_like' => true]);
$counts = web('PUT', $watch.'/reaction', 200, ['is_like' => false]);
verify(json_decode($counts, true) === ['reaction' => false, 'likes' => 0, 'dislikes' => 1], 'Reaction replacement');
verify(! str_contains(web('GET', '/liked', 200), 'Public clip'), 'Dislikes excluded');
web('DELETE', $watch.'/reaction', 200);
verify($video->likes()->count() === 0, 'Remove reaction');
web('POST', $watch.'/comments', 302, ['body' => 'A great clip.']);
web('POST', $watch.'/comments', 302, ['body' => 'I agree.', 'parent_id' => $video->comments()->first()->id]);
verify($video->comments()->count() === 2, 'Comment and reply');
$parent = $video->comments()->whereNull('parent_id')->first();
$reply = $parent->replies()->first();
$foreign = $video->comments()->create(['user_id' => $owner->id, 'body' => 'Owner comment.']);
web('POST', $watch.'/comments', 422, ['body' => '  ']);
web('POST', $watch.'/comments', 422, ['body' => 'Too deep', 'parent_id' => $reply->id]);
web('DELETE', $watch.'/comments/'.$foreign->id, 403);
web('DELETE', $watch.'/comments/'.$parent->id, 302);
$thread = web('GET', $watch, 200);
verify(! str_contains($thread, 'A great clip.') && str_contains($thread, 'I agree.'), 'Reply survives parent deletion');
web('DELETE', $watch.'/comments/'.$reply->id, 302);
verify(! str_contains(web('GET', $watch, 200), 'I agree.'), 'Reply deletion');
verify(! str_contains(web('GET', '/playlists/'.$playlist->id, 200), 'Private recording'), 'Public playlist visibility');
web('POST', $watch.'/playlists', 404, ['playlist_id' => $playlist->id, 'saved' => false]);
$newList = json_decode(web('POST', $watch.'/playlists', 200, ['title' => 'After work', 'saved' => true]), true);
web('POST', $watch.'/playlists', 200, ['playlist_id' => $newList['id'], 'saved' => true]);
verify($viewer->playlists()->first()->videos()->count() === 1, 'No duplicate playlist items');
verify(str_contains(web('GET', '/playlists', 200), 'Public clip'), 'Private playlist library');
verify(str_contains(web('GET', '/playlists/'.$newList['id'], 200), 'Public clip'), 'Personal playlist detail');
web('POST', $watch.'/playlists', 200, ['playlist_id' => $newList['id'], 'saved' => false]);
verify(! $viewer->playlists()->first()->videos()->exists(), 'Remove saved video');
web('PUT', '/watch/'.$private->public_id.'/reaction', 403, ['is_like' => true]);
web('POST', '/watch/'.$private->public_id.'/playlists', 403, ['playlist_id' => $newList['id'], 'saved' => true]);
web('POST', '/watch/'.$private->public_id.'/play', 403);
$path = '/studio/videos/'.$video->id;
web('GET', $path.'/edit', 403);
web('PATCH', $path, 403, ['title' => 'Unauthorized']);
web('DELETE', $path, 403);
verify(! str_contains(web('GET', '/studio', 200), 'Public clip'), 'Studio must be owner scoped');
web('POST', '/logout', 302);
web('POST', '/login', 302, ['email' => $owner->email, 'password' => 'Testing123!']);
web('GET', '/playlists/'.$newList['id'], 404);
web('GET', '/studio/videos/'.$video->id, 200);
foreach (['/channels', '/channels/create', '/settings/channel', '/profile', '/studio/analytics', '/studio/videos'] as $url) {
    web('GET', $url, 200);
}
web('POST', '/channels', 302, ['name' => 'Second channel', 'handle' => '@second']);
verify($owner->fresh()->activeChannel->handle === 'second', 'Select newly created channel');
web('PUT', '/settings/channel/active', 302, ['channel_id' => $channel->id]);
web('GET', $path.'/edit', 200);
web('PATCH', $path, 302, ['title' => 'Edited title', 'user_id' => $viewer->id]);
verify($video->fresh()->user_id === $owner->id && str_contains(web('GET', '/studio', 200), 'Edited title'), 'Owner edit');
web('DELETE', $path, 302);
verify($video->fresh()->trashed(), 'Soft delete');
web('GET', '/watch/'.$video->public_id, 404);

// Use a separate disk so testing an upload never replaces a real file.
$temporary = sys_get_temp_dir().'/streamme-'.bin2hex(random_bytes(12));
config(['filesystems.disks.public.root' => $temporary]);
Storage::forgetDisk('public');
$disk = Storage::disk('public');
try {
    web('GET', '/upload', 200);
    $fields = ['title' => 'Night over Earth', 'category' => 'music', 'visibility' => 'unlisted'];
    web('POST', '/upload', 422, $fields, ['video' => UploadedFile::fake()->createWithContent('invalid.mp4', 'no video')]);
    $file = new UploadedFile(__DIR__.'/Fixtures/earth.mp4', 'earth.mp4', test: true);
    $response = web('POST', '/upload', 201, $fields, ['video' => $file]);
    $uploaded = Video::whereTitle('Night over Earth')->firstOrFail();
    verify(str_contains($response, $uploaded->public_id) && $uploaded->duration === 31, 'Watch redirect and duration');
    verify($disk->exists($uploaded->video_path) && $disk->exists($uploaded->thumbnail_path), 'Playback file and automatic poster');
    verify(! Video::discoverable()->whereKey($uploaded->id)->exists(), 'Unlisted video excluded from feed');
    web('POST', '/logout', 302);
    web('GET', '/watch/'.$uploaded->public_id, 401);
    web('POST', '/login', 302, ['email' => $viewer->email, 'password' => 'Testing123!']);
    web('POST', '/watch/'.$uploaded->public_id.'/play', 204);
    verify(str_contains(web('GET', '/history', 200), $uploaded->title), 'Unlisted playback in personal history');
    $uploaded->update(['visibility' => 'private']);
    verify(! str_contains(web('GET', '/history', 200), $uploaded->title), 'History respects changed visibility');
    web('GET', '/video-media/'.$uploaded->public_id.'/thumbnail', 403);
} finally {
    $disk->deleteDirectory('videos');
    $disk->deleteDirectory('thumbnails');
    if (is_dir($temporary)) {
        rmdir($temporary);
    }
}
function latestCode(): string
{
    $message = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    preg_match('/code is (\d{6})/', $message->getTextBody(), $matches);

    return $matches[1];
}

verify($viewer->fresh()->email_verified_at !== null, 'Email verification');
web('PATCH', '/profile', 302, ['name' => 'Sam S', 'email' => $viewer->email, 'username' => 'sams', 'notify_uploads' => 0]);
web('POST', '/profile/two-factor', 302, ['current_password' => 'Testing123!']);
$otp = new Google2FA;
$key = session('enrollment.secret');
web('PUT', '/profile/two-factor', 302, ['code' => $otp->getCurrentOtp($key)]);
$recovery = session('backup')[0];
web('POST', '/logout', 302);
$credentials = ['email' => $viewer->email, 'password' => 'Testing123!'];
web('POST', '/login', 422, $credentials);
web('POST', '/login', 302, $credentials + ['code' => $otp->getCurrentOtp($key)]);
web('POST', '/logout', 302);
web('POST', '/login', 302, $credentials + ['code' => $recovery]);
web('DELETE', '/profile/two-factor', 302, ['current_password' => 'Testing123!']);
web('POST', '/logout', 302);
web('GET', '/forgot-password', 200);
web('POST', '/forgot-password', 302, ['email' => $viewer->email]);
$reset = latestCode();
web('POST', '/forgot-password/confirm', 302, ['code' => $reset]);
web('POST', '/forgot-password/confirm', 422, ['code' => $reset]);
$change = ['password' => 'NewPassword42!', 'password_confirmation' => 'NewPassword42!'];
web('POST', '/forgot-password/reset', 302, $change);
web('POST', '/forgot-password/reset', 422, $change);
web('POST', '/login', 302, ['email' => $viewer->email, 'password' => $change['password']]);
echo "PASS accounts, verification, reset, two-factor login, channels, studio, search, feeds, uploads, playback, subscriptions, history, reactions, comments and playlists\n";
