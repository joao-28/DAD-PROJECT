<?php

namespace App\Http\Controllers;

use App\Http\Resources\LadderEntryResource;
use App\Models\User;

class LadderController extends Controller
{
    public function index()
    {
        $paginator = User::query()
            ->withCount([
                'gamesAsWhite as white_games_count' => fn ($query) => $query->where('status', 'finished'),
                'gamesAsBlack as black_games_count' => fn ($query) => $query->where('status', 'finished'),
            ])
            ->orderByDesc('rating')
            ->orderBy('id')
            ->paginate(25);

        $position = ($paginator->currentPage() - 1) * $paginator->perPage();

        $paginator->setCollection(
            $paginator->getCollection()->map(function (User $user) use (&$position): object {
                $position++;

                return (object) [
                    'position' => $position,
                    'user' => $user,
                    'rating' => (int) $user->rating,
                    'rating_deviation' => (int) $user->rating_deviation,
                    'games_played' => (int) $user->white_games_count + (int) $user->black_games_count,
                ];
            }),
        );

        return LadderEntryResource::collection($paginator);
    }
}
