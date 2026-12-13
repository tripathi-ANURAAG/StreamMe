<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\User;
use App\Support\Media;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ChannelSettingsController
{
    public function index(Request $request): View
    {
        $channels = $request->user()->channels()->withCount('videos')->orderBy('name')->get();

        return view('channels.index', compact('channels'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['handle' => is_string($request->handle) ? Str::lower(Str::chopStart($request->handle, '@')) : null]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'handle' => ['required', 'regex:/^[a-z0-9_][a-z0-9_-]{2,39}$/', 'unique:channels', 'unique:users'],
            'description' => ['nullable', 'string', 'max:1024'],
            'avatar' => Media::IMAGE,
        ]);
        try {
            Media::replace($request->only('avatar'), function ($images) use ($user, $data) {
                $channel = $user->channels()->create([
                    'name' => $data['name'], 'handle' => $data['handle'], 'slug' => $data['handle'],
                    'description' => $data['description'] ?? null, 'country_id' => $user->country_id,
                    'image' => $images['avatar'] ?? null,
                ]);
                $user->selectChannel($channel);

                return [];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => 'That handle is already taken.']);
        }

        return to_route('channels.index')->with('status', 'Channel created and selected.');
    }

    public function edit(Request $request): View
    {
        $user = $request->user();
        $channels = $user->channels()->get();
        $channel = $channels->firstWhere('id', $user->channel_id);
        abort_unless($channel, 404);

        $countries = Country::where('disabled', false)->orderBy('country')->get();

        return view('settings.channel', compact('channel', 'channels', 'countries'));
    }

    public function select(Request $request): RedirectResponse
    {
        $request->validate(['channel_id' => ['required', 'integer']]);
        $user = $request->user();
        $user->selectChannel($user->channels()->findOrFail($request->channel_id));

        return to_route('settings.channel');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $channel = $user->channels()->findOrFail($user->channel_id);
        $request->merge(['handle' => is_string($request->handle) ? Str::lower(Str::chopStart($request->handle, '@')) : null]);
        $data = $request->validate([
            'channel_id' => ['sometimes', 'integer', Rule::in([$channel->id])],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'channel_name' => ['required', 'string', 'max:100'],
            'handle' => ['required', 'regex:/^[a-z0-9_][a-z0-9_-]{2,39}$/',
                Rule::unique('channels')->ignore($channel), Rule::unique('users')->ignore($user)],
            'bio' => ['nullable', 'string', 'max:1024'],
            'tags' => ['nullable', 'string', 'max:500'],
            'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')->where('disabled', false)],
            'avatar' => Media::IMAGE,
            'banner' => Media::IMAGE,
        ], ['channel_id.in' => 'The active channel changed. Refresh and try again.']);

        try {
            Media::replace($request->only(['avatar', 'banner']), function ($images) use ($user, $channel, $data) {
                $account = User::lockForUpdate()->findOrFail($user->id);
                abort_unless($account->channel_id === $channel->id, 409);
                $current = $account->channels()->lockForUpdate()->findOrFail($channel->id);
                $old = ['avatar' => $current->image, 'banner' => $current->cover];
                $primary = $account->handle === $current->handle;

                $current->update([
                    'name' => $data['channel_name'], 'handle' => $data['handle'], 'slug' => $data['handle'],
                    'description' => $data['bio'] ?? null,
                    'country_id' => array_key_exists('country_id', $data) ? $data['country_id'] : $current->country_id,
                    'tags' => array_key_exists('tags', $data)
                        ? collect(explode(',', $data['tags'] ?? ''))->map(fn ($tag) => trim($tag))->filter()->unique()->values()->all()
                        : $current->tags,
                    'image' => $images['avatar'] ?? $current->image,
                    'cover' => $images['banner'] ?? $current->cover,
                ]);

                $account->name = $data['name'] ?? $account->name;
                if ($primary) {
                    $account->fill([
                        'channel_name' => $current->name, 'handle' => $current->handle, 'bio' => $current->description,
                        'avatar' => $current->image, 'banner' => $current->cover,
                    ]);
                }
                $account->save();

                return $old;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => 'That handle is already taken.']);
        }

        return to_route('settings.channel')->with('status', 'Channel settings saved.');
    }
}
