<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WatchActionController
{
    public function reaction(Request $request, Video $video): JsonResponse
    {
        $user = $request->user();
        $target = ['user_id' => $user->id];
        if ($request->isMethod('delete')) {
            $video->likes()->where($target)->delete();
            $reaction = null;
        } else {
            $request->validate(['is_like' => ['required', 'boolean']]);
            $reaction = $request->boolean('is_like');
            $video->likes()->updateOrCreate($target, ['is_like' => $reaction]);
        }

        return response()->json([
            'reaction' => $reaction,
            'likes' => $video->likes()->where('is_like', true)->count(),
            'dislikes' => $video->likes()->where('is_like', false)->count(),
        ]);
    }

    public function playlist(Request $request, Video $video): JsonResponse
    {
        $data = $request->validate([
            'playlist_id' => ['nullable', 'integer', 'required_without:title'],
            'title' => ['nullable', 'string', 'max:150', 'required_without:playlist_id'],
            'visibility' => ['sometimes', 'required', 'in:private,public'],
            'saved' => ['required', 'boolean'],
        ]);
        $user = $request->user();
        $saved = $request->boolean('saved');
        $playlist = DB::transaction(function () use ($user, $video, $data, $saved) {
            if (isset($data['playlist_id'])) {
                $playlist = $user->playlists()->lockForUpdate()->findOrFail($data['playlist_id']);
            } else {
                abort_unless($saved, 422);
                $playlist = $user->playlists()->create([
                    'channel_id' => $user->channel_id, 'title' => $data['title'],
                    'visibility' => $data['visibility'] ?? 'private',
                ]);
            }
            if ($saved) {
                if (! $playlist->videos()->whereKey($video->id)->exists()) {
                    $next = DB::table('playlist_video')->where('playlist_id', $playlist->id)->max('position') + 1;
                    $playlist->videos()->attach($video->id, ['position' => $next]);
                }
            } else {
                $playlist->videos()->detach($video->id);
            }

            return $playlist;
        }, 3);

        return response()->json(['id' => $playlist->id, 'title' => $playlist->title, 'saved' => $saved]);
    }

    public function comment(Request $request, Video $video)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('comments', 'id')
                ->where('video_id', $video->id)->whereNull('parent_id')->whereNull('deleted_at')],
        ]);
        $video->comments()->create($data + ['user_id' => $request->user()->id]);

        return to_route('watch', $video->public_id)->withFragment('comments');
    }

    public function destroyComment(Request $request, Video $video, Comment $comment)
    {
        abort_unless($comment->video_id === $video->id, 404);
        abort_unless($comment->user_id === $request->user()->id, 403);
        $comment->delete();

        return to_route('watch', $video->public_id)->withFragment('comments')->with('status', 'Comment deleted.');
    }

    public function library(Request $request)
    {
        $user = $request->user();
        $playlists = $user->playlists()->whereHas('channel.user')
            ->withCount(['videos' => fn ($q) => $q->viewableBy($user)])
            ->with(['videos' => fn ($q) => $q->viewableBy($user)->with('channel')->limit(3)])
            ->latest()->paginate(10);

        return view('playlists', compact('playlists'));
    }
}
