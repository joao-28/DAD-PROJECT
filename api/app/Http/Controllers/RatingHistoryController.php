<?php

namespace App\Http\Controllers;

use App\Http\Resources\RatingHistoryResource;
use App\Models\RatingHistory;
use App\Models\User;
use Illuminate\Http\Request;

class RatingHistoryController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->integer('user_id') ?: $request->user()?->id;

        if (! $userId) {
            abort(401);
        }

        $user = User::query()->findOrFail($userId);

        $history = RatingHistory::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->paginate(20);

        return RatingHistoryResource::collection($history);
    }
}
