<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Channel;
use App\Models\Playlist;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BrowseController
{
    public function index(Request $request): View
    {
        $request->validate(['q' => 'nullable|string|max:255', 'category' => 'nullable|string|max:64']);
        $query = str((string) $request->query('q'))->squish()->toString();
        // Match filename separators and spaces interchangeably, including partial words.
        $text = preg_replace('/\.(mov|mp4|webm)$/i', '', $query);
        $words = preg_split('/[^\pL\pM\pN\pS]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $like = '%'.implode('%', $words).'%';
        // SQLite's built-in LIKE folds ASCII only. Keep its fast path for ASCII searches.
        $column = static fn (string $field) => $field;
        if (! mb_check_encoding($like, 'ASCII') && DB::getDriverName() === 'sqlite') {
            $fold = static fn (?string $value) => mb_convert_case($value ?? '', MB_CASE_FOLD, 'UTF-8');
            DB::connection()->getPdo()->createFunction('streamme_fold', $fold, 1);
            $like = $fold($like);
            $column = static fn (string $field) => DB::raw("streamme_fold($field)");
        }
        $channelMatch = fn ($q) => $q->whereLike($column('name'), $like)->orWhereLike($column('handle'), $like);
        $category = $request->query('category');
        $categories = Category::orderBy('id')->get();
        if ($category === 'tech' && ! $categories->contains('slug', 'tech')) {
            $category = 'technology';
        }
        $channels = ! $words ? collect() : Channel::whereHas('user')
            ->where($channelMatch)
            ->limit(8)->get();

        $videos = Video::discoverable()->with('channel')
            ->when($query !== '' && ! $words, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($words, fn ($q) => $q->where(fn ($q) => $q->whereLike($column('title'), $like)
                ->orWhereLike($column('description'), $like)->orWhereLike($column('category'), $like)
                ->orWhereHas('categoryRecord', fn ($q) => $q->whereLike($column('name'), $like))
                ->orWhereHas('channel', $channelMatch)
                ->orWhereHas('user', fn ($q) => $q->whereLike($column('channel_name'), $like)->orWhereLike($column('handle'), $like))))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->latest('published_at')->orderByDesc('id')->paginate(12)->withQueryString();

        return view($request->routeIs('search') ? 'search' : 'home', compact('videos', 'categories', 'channels', 'query', 'category'));
    }

    public function subscriptions(Request $request): View
    {
        $channels = $request->user()->subscribedChannels()->whereHas('user')->get();
        $videos = Video::discoverable()->with('channel')->whereIn('channel_id', $channels->modelKeys())
            ->latest('published_at')->orderByDesc('id')->paginate(12);

        return view('home', compact('channels', 'videos') + ['title' => 'Subscriptions']);
    }

    public function downloadStatus(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|max:40', 'ids.*' => 'uuid']);
        $user = $request->user();
        $available = Video::viewableBy($user)->where('status', 'ready')
            ->whereIn('public_id', $data['ids'])->pluck('public_id');

        return response()->json(['account' => $user->browserKey(), 'available' => $available])
            ->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request): View
    {
        $user = $request->user();
        $videos = $user->watchedVideos()->viewableBy($user)->with('channel')->orderByDesc('watch_histories.id')->paginate(12);

        return view('home', ['title' => 'Watch history', 'videos' => $videos, 'channels' => collect()]);
    }

    public function clearHistory(Request $request)
    {
        $request->user()->watchHistories()->delete();

        return to_route('history')->with('status', 'Watch history cleared.');
    }

    public function notifications(Request $request): View
    {
        $notifications = $request->user()->notifications()->whereHas('video', fn ($q) => $q->discoverable())
            ->with('video.channel')->latest('created_at')->orderByDesc('id')->paginate(15);

        return view('notifications', compact('notifications'));
    }

    public function markRead(Request $request)
    {
        $request->user()->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        return to_route('notifications');
    }

    public function liked(Request $request): View
    {
        $user = $request->user();
        $videos = Video::viewableBy($user)->with('channel')
            ->join('likes', 'likes.video_target', '=', 'videos.id')
            ->where('likes.user_id', $user->id)->where('likes.is_like', true)
            ->latest('likes.updated_at')->orderByDesc('likes.id')->paginate(12, ['videos.*']);

        return view('home', ['title' => 'Liked videos', 'videos' => $videos, 'channels' => collect()]);
    }

    public function playlist(Request $request, Playlist $playlist): View
    {
        $owner = $request->user()?->id === $playlist->user_id;
        abort_unless($playlist->channel?->user && ($owner || $playlist->visibility !== 'private'), 404);
        $videos = $playlist->videos()->with('channel')
            ->when($owner, fn ($q) => $q->viewableBy($request->user()), fn ($q) => $q->discoverable())
            ->orderBy('videos.id')->paginate(12);

        return view('playlist', compact('playlist', 'videos', 'owner'));
    }
}
