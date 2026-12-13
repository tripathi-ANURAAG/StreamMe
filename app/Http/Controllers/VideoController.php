<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadVideoRequest;
use App\Models\Category;
use App\Models\Video;
use App\Support\Media;
use App\Support\VideoProcessor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class VideoController
{
    public function create(Request $request): View
    {
        $channel = $request->user()->activeChannel;
        abort_unless($channel && $channel->user_id === $request->user()->id, 403);

        return view('upload', [
            'channel' => $channel, 'categories' => Category::orderBy('name')->get(),
            'limits' => UploadVideoRequest::limits(), 'sizeMessage' => UploadVideoRequest::sizeMessage(),
        ]);
    }

    public function store(UploadVideoRequest $request, VideoProcessor $processor)
    {
        $user = $request->user();
        $channel = $user->channels()->findOrFail($user->channel_id);
        $data = $request->safe()->only(['title', 'description', 'category', 'visibility']);
        $data['tags'] = collect(explode(',', $request->input('tags') ?? ''))->map(fn ($tag) => trim($tag))
            ->reject(fn ($tag) => $tag === '')->unique()->values()->all();

        $media = null;
        try {
            $media = $processor->store($request->file('video'), $request->file('thumbnail'));
            $video = DB::transaction(function () use ($user, $channel, $data, $media) {
                $now = now();
                $video = $channel->videos()->make($data + [
                    'user_id' => $user->id, 'status' => 'ready',
                    'video_path' => $media['video_path'], 'thumbnail_path' => $media['thumbnail_path'],
                    'duration' => $media['duration'],
                    'published_at' => $data['visibility'] === 'private' ? null : $now,
                ]);
                $video->created_at = $now;
                $video->save();
                $video->renditions()->create([
                    'height' => $media['height'], 'path' => $video->video_path, 'status' => 'ready',
                ]);
                $video->notifySubscribers();

                return $video;
            });
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            if ($media) {
                Storage::disk('public')->delete([$media['video_path'], $media['thumbnail_path']]);
            }
            report($error);
            throw ValidationException::withMessages(['video' => 'Could not process or save this upload. Please retry or check server storage and FFmpeg.']);
        }

        $url = route('watch', $video->public_id);

        return $request->expectsJson() ? response()->json(['url' => $url], 201) : redirect($url);
    }

    public function details(Request $request, Video $video): View
    {
        $video->loadSum('viewEvents', 'watched_seconds');

        return view('studio.detail', $this->watch($request, $video)->getData());
    }

    public function watch(Request $request, Video $video): View
    {
        $video->loadMissing('channel.user');
        Gate::authorize('view', $video);
        $user = $request->user();
        $channel = $video->channel->loadCount('subscribers');
        $video->loadCount(['comments', 'likes as positive' => fn ($q) => $q->where('is_like', true),
            'likes as negative' => fn ($q) => $q->where('is_like', false)]);
        $related = Video::discoverable()->whereKeyNot($video->id)->with('channel')
            ->orderByRaw('CASE WHEN category = ? THEN 0 WHEN channel_id = ? THEN 1 ELSE 2 END', [$video->category, $video->channel_id])
            ->latest('published_at')->limit(8)->get();
        $popular = $request->query('comments') === 'popular';
        $comments = $video->comments()->withTrashed()->whereNull('parent_id')
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereHas('replies'))
            ->with(['user', 'replies.user'])
            ->when($popular, fn ($q) => $q->withCount('replies')->orderByDesc('replies_count'))
            ->latest()->paginate(12)->withQueryString()->fragment('comments');

        return view('watch', compact('video', 'channel', 'related', 'comments', 'popular') + [
            'subscribed' => $user?->subscriptions()->where('channel_id', $channel->id)->exists(),
            'reaction' => $user ? $video->likes()->where('user_id', $user->id)->first()?->is_like : null,
            'playlists' => $user?->playlists()->withExists(['videos as saved' => fn ($q) => $q->whereKey($video->id)])
                ->orderBy('title')->get(),
        ]);
    }

    public function media(Video $video, string $kind): BinaryFileResponse
    {
        Gate::authorize('view', $video);

        return Media::response($kind === 'video' ? $video->video_path : $video->thumbnail_path);
    }

    private function playbackId(Request $request, Video $video): string
    {
        $key = hash_hmac('sha256', $request->session()->getId().':'.$video->public_id, config('app.key'));

        return (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $key);
    }

    public function progress(Request $request, Video $video)
    {
        Gate::authorize('view', $video);
        $data = $request->validate([
            'seconds' => ['required', 'integer', 'min:1', 'max:30'],
            'position' => ['required', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($request, $video, $data) {
            $event = $video->viewEvents()->where('playback_id', $this->playbackId($request, $video))
                ->lockForUpdate()->firstOrFail();
            $elapsed = max(0, now()->timestamp - $event->started_at->timestamp);
            $event->update(['watched_seconds' => min($elapsed, $video->duration, $event->watched_seconds + $data['seconds'])]);
            $request->user()?->watchHistories()->where('video_id', $video->id)
                ->update(['position_seconds' => min($video->duration, $data['position'])]);
        }, 3);

        return response()->noContent();
    }

    public function play(Request $request, Video $video)
    {
        Gate::authorize('view', $video);
        $user = $request->user();
        // A stable, opaque key also deduplicates concurrent starts from multiple tabs.
        $playback = $this->playbackId($request, $video);
        DB::transaction(function () use ($user, $video, $playback) {
            if ($user) {
                $user->watchHistories()->updateOrCreate(['video_id' => $video->id], ['watched_at' => now()]);
            }
            $event = $video->viewEvents()->firstOrCreate(['playback_id' => $playback], [
                'user_id' => $user?->id, 'country_id' => $user?->country_id, 'started_at' => now(),
            ]);
            if ($event->wasRecentlyCreated) {
                $video->increment('views');
            }
        }, 3);

        return response()->noContent()->header('X-Video-Views', $video->views);
    }
}
