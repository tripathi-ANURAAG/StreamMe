<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ChannelController
{
    public function show(Request $request, Channel $handle): View
    {
        $channel = $handle->loadCount(['subscribers', 'videos' => fn ($q) => $q->discoverable()]);
        $tab = $request->query('tab', 'videos');
        abort_unless(in_array($tab, ['videos', 'playlists', 'about'], true), 404);
        $sort = $request->query('sort', 'latest');
        $videos = $playlists = null;

        if ($tab === 'videos') {
            $query = $channel->videos()->discoverable()->with('channel');
            match ($sort) {
                'popular' => $query->orderByDesc('views'),
                'oldest' => $query->oldest('published_at'),
                default => $query->latest('published_at'),
            };
            $videos = $query->orderByDesc('id')->paginate(16)->withQueryString();
        } elseif ($tab === 'playlists') {
            $playlists = $channel->playlists()->where('user_id', $channel->user_id)
                ->where('visibility', 'public')->with(['videos' => fn ($q) => $q->discoverable()->with('channel')])
                ->latest()->paginate(8)->withQueryString();
        } else {
            $channel->load('country');
        }

        $subscribed = $request->user()?->subscriptions()->where('channel_id', $channel->id)->exists();

        return view('channels.show', compact('channel', 'subscribed', 'videos', 'playlists', 'tab', 'sort'));
    }

    public function image(Channel $handle, string $kind): BinaryFileResponse
    {
        return Media::response($kind === 'avatar' ? $handle->image : $handle->cover);
    }
}
