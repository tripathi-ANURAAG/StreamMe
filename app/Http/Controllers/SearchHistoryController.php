<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SearchHistoryController
{
    public function __invoke(Request $request)
    {
        $request->validate(['q' => 'required|string|max:255']);
        $term = Str::squish($request->input('q'));
        $key = hash('sha256', Str::lower($term));

        $recent = DB::transaction(function () use ($request, $term, $key) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $user->searchHistories()->where('fingerprint', $key)->delete();
            if ($request->isMethod('post')) {
                $user->searchHistories()->create(['query' => $term, 'fingerprint' => $key]);
            }
            $rows = $user->searchHistories()->latest('id')->get();
            if ($rows->count() > 10) {
                $user->searchHistories()->whereKey($rows->slice(10)->modelKeys())->delete();
            }

            return $rows->take(10)->pluck('query');
        }, 3);

        return response()->json($recent)->header('Cache-Control', 'no-store');
    }
}
