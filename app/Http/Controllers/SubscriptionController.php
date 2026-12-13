<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController
{
    public function store(Request $request, Channel $handle): RedirectResponse|JsonResponse
    {
        abort_if($handle->user_id === $request->user()->id, 403);
        $request->user()->subscriptions()->firstOrCreate(['channel_id' => $handle->id]);

        return $request->expectsJson()
            ? response()->json(['subscribed' => true, 'count' => $handle->subscribers()->count()])
            : back()->with('status', 'Subscribed to '.$handle->name.'.');
    }

    public function destroy(Request $request, Channel $handle): RedirectResponse|JsonResponse
    {
        $request->user()->subscriptions()->where('channel_id', $handle->id)->delete();

        return $request->expectsJson()
            ? response()->json(['subscribed' => false, 'count' => $handle->subscribers()->count()])
            : back()->with('status', 'Unsubscribed from '.$handle->name.'.');
    }
}
