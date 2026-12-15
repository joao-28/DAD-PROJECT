<?php

namespace App\Http\Controllers;

use App\Http\Resources\LadderEntryResource;
use App\Models\RatingHistory;
use App\Models\User;
use Illuminate\Http\Request;

class LadderController extends Controller
{
    public function index(Request $request)
    {
        $requestedFormat = $request->string('format')->toString();
        $format = in_array($requestedFormat, User::RATING_FORMATS, true) ? $requestedFormat : null;

        $ratingColumn = $format !== null ? 'rating_'.$format : 'rating';
        $deviationColumn = $format !== null ? 'rating_'.$format.'_deviation' : 'rating_deviation';

        $paginator = User::query()
            ->withCount([
                'gamesAsWhite as white_games_count' => fn ($query) => $query->where('status', 'finished'),
                'gamesAsBlack as black_games_count' => fn ($query) => $query->where('status', 'finished'),
            ])
            ->addSelect([
                'rated_games' => RatingHistory::query()
                    ->selectRaw('count(*)')
                    ->whereColumn('rating_histories.user_id', 'users.id')
                    ->when($format !== null, fn ($query) => $query->where('format', $format)),
            ])
            ->orderByDesc($ratingColumn)
            ->orderBy('id')
            ->paginate(25);

        $position = ($paginator->currentPage() - 1) * $paginator->perPage();

        $paginator->setCollection(
            $paginator->getCollection()->map(function (User $user) use (&$position, $ratingColumn, $deviationColumn, $format): object {
                $position++;

                $rating = (int) $user->{$ratingColumn};
                $ratedGames = (int) $user->rated_games;

                return (object) [
                    'position' => $position,
                    'user' => $user,
                    'format' => $format,
                    'rating' => $rating,
                    'rating_deviation' => (int) $user->{$deviationColumn},
                    'rated_games' => $ratedGames,
                    'is_provisional' => $ratedGames < 10 || $rating < 1200,
                    'games_played' => (int) $user->white_games_count + (int) $user->black_games_count,
                ];
            }),
        );

        return LadderEntryResource::collection($paginator);
    }

    public function me(Request $request): array
    {
        $user = $request->user();
    
        $position = User::query()
            ->where(fn ($query) => $query
                ->where('rating', '>', $user->rating)
                ->orWhere(fn ($query) => $query
                    ->where('rating', $user->rating)
                    ->where('id', '<', $user->id)))
            ->count() + 1;
    
        return [
            'position' => $position,
            'rating' => (int) $user->rating,
        ];
    }
}
