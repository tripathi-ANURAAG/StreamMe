<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Video;
use App\Models\VideoView;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StudioController
{
    private function events(Request $request)
    {
        return VideoView::whereHas('video.channel', fn ($q) => $q->where('user_id', $request->user()->id));
    }

    private function week(Request $request): array
    {
        $today = today();
        $events = $this->events($request)->where('started_at', '>=', $today->copy()->subDays(6))
            ->selectRaw('DATE(started_at) AS day, COUNT(*) AS total')->groupByRaw('DATE(started_at)')
            ->pluck('total', 'day');
        $week = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $week[$day->format('D')] = $events[$day->toDateString()] ?? 0;
        }

        return $week;
    }

    private function subscribers(Request $request): int
    {
        return $request->user()->channels()->withCount('subscribers')->get()->sum('subscribers_count');
    }

    public function analytics(Request $request): View
    {
        $totals = $this->events($request)->selectRaw('COUNT(*) AS views, SUM(watched_seconds) AS seconds')->first();
        $country = $this->events($request)->join('countries', 'countries.id', '=', 'video_views.country_id')
            ->groupBy('countries.country')->orderByRaw('COUNT(*) DESC')->orderBy('country')->value('country');

        return view('studio.analytics', [
            'week' => $this->week($request), 'totals' => $totals, 'country' => $country,
            'subscribers' => $this->subscribers($request),
        ]);
    }

    public function videos(Request $request): View
    {
        $videos = $request->user()->videos()->whereHas('channel')->with('channel')
            ->latest()->orderByDesc('id')->paginate(12);

        return view('studio.videos', compact('videos'));
    }

    public function index(Request $request): View
    {
        $owned = $request->user()->videos()->whereHas('channel')
            ->withCount(['comments', 'likes' => fn ($q) => $q->where('is_like', true)]);
        $stats = DB::query()->fromSub((clone $owned)->toBase(), 'owned')
            ->selectRaw('COUNT(*) AS videos, SUM(views) AS views, SUM(likes_count) AS likes, SUM(comments_count) AS comments')
            ->first();
        $videos = $owned->with('channel')->latest()->orderByDesc('id')->paginate(12);
        $recent = $this->events($request)->where('started_at', '>=', today()->subDays(27))
            ->selectRaw('COUNT(*) AS views, SUM(watched_seconds) AS seconds')->first();

        return view('studio.index', compact('videos', 'stats', 'recent') + [
            'week' => $this->week($request), 'subscribers' => $this->subscribers($request),
        ]);
    }

    public function edit(Video $video): View
    {
        return view('studio.edit', ['video' => $video, 'categories' => Category::orderBy('name')->get()]);
    }

    public function update(Request $request, Video $video): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:10000'],
            'tags' => ['nullable', 'string', 'max:500'],
            'visibility' => ['sometimes', 'required', 'in:public,unlisted,private'],
            'category' => ['sometimes', 'required', 'string', 'exists:categories,slug'],
            'thumbnail' => Media::IMAGE,
        ]);
        unset($data['thumbnail']);
        if (array_key_exists('tags', $data)) {
            $data['tags'] = collect(explode(',', $data['tags'] ?? ''))->map(fn ($tag) => trim($tag))
                ->filter(fn ($tag) => $tag !== '')->unique()->values()->all();
        }

        Media::replace($request->only('thumbnail'), function ($images) use ($video, $data) {
            $current = Video::where('user_id', $video->user_id)->lockForUpdate()->findOrFail($video->id);
            $old = $current->thumbnail_path;
            if (isset($images['thumbnail'])) {
                $data['thumbnail_path'] = $images['thumbnail'];
            }
            if (isset($data['visibility']) && $data['visibility'] !== 'private' && ! $current->published_at) {
                $data['published_at'] = now();
            }
            $current->update($data);
            if ($current->wasChanged('visibility')) {
                $current->notifySubscribers();
            }

            return ['thumbnail' => $old];
        });

        return to_route('studio')->with('status', 'Video updated.');
    }

    public function destroy(Video $video): RedirectResponse
    {
        $video->delete();

        return to_route('studio')->with('status', 'Video deleted.');
    }
}
