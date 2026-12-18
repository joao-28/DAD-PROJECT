<?php

namespace App\Http\Controllers;

use App\Http\Requests\GameActionRequest;
use App\Http\Requests\MakeMoveRequest;
use App\Http\Requests\StoreGameRequest;
use App\Http\Resources\GameResource;
use App\Http\Resources\MoveResource;
use App\Models\Game;
use App\Models\RatingHistory;
use App\Models\User;
use App\Services\GameSettlementService;
use App\Services\RankedGameService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    public function __construct(
        private readonly GameSettlementService $settlements,
        private readonly RankedGameService $rankedGames,
    ) {}

    public function index(Request $request)
    {
        
        $user = $request->user();
        $query = Game::query()
            ->with([
                'whitePlayer',
                'blackPlayer',
                'winner',
                'ratingHistories' => fn ($query) => $query->where('user_id', $user?->id ?? 0),
            ])
            ->withCount('moves')
            ->latest('id');

        if ($request->boolean('mine')) {
            if ($user === null) {
                abort(401);
            }

            $query->where(function ($query) use ($user): void {
                $query->where('white_player_id', $user->id)
                    ->orWhere('black_player_id', $user->id);
            });
        } else {
            $query->where('is_public', true);
        }

        foreach (['status', 'time_control'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, (string) $request->string($filter));
            }
        }

        if ($request->filled('tournament_id')) {
            $query->where('tournament_id', $request->integer('tournament_id'));
        }

        return GameResource::collection($query->paginate(20));
    }

    public function stats(Request $request)
    {
        $user = $request->user();

        $games = Game::query()
            ->where(function ($query) use ($user): void {
                $query->where('white_player_id', $user->id)
                    ->orWhere('black_player_id', $user->id);
            })
            ->where('status', 'finished')
            ->get(['white_player_id', 'black_player_id', 'result', 'time_control']);

        $summary = ['games' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0];
        $formats = [
            'blitz' => ['games' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0],
            'rapid' => ['games' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0],
            'classical' => ['games' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0],
        ];

        foreach ($games as $game) {
            $isWhite = (int) $game->white_player_id === (int) $user->id;
            $outcome = match ($game->result) {
                'draw' => 'draws',
                'white' => $isWhite ? 'wins' : 'losses',
                'black' => $isWhite ? 'losses' : 'wins',
                default => null,
            };

            if ($outcome === null) {
                continue;
            }

            $summary['games']++;
            $summary[$outcome]++;

            $format = $game->time_control;

            if (isset($formats[$format])) {
                $formats[$format]['games']++;
                $formats[$format][$outcome]++;
            }
        }

        $summary['win_rate'] = $summary['games'] > 0
            ? round($summary['wins'] / $summary['games'] * 100, 1)
            : 0;

        $historyByFormat = RatingHistory::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get()
            ->groupBy('format');

        $ratingHistory = collect(User::RATING_FORMATS)
            ->mapWithKeys(function (string $format) use ($historyByFormat): array {
                $entries = $historyByFormat->get($format, collect())
                    ->take(-50)
                    ->values()
                    ->map(fn (RatingHistory $entry): array => [
                        'id' => $entry->id,
                        'game_id' => $entry->game_id,
                        'rating_before' => (int) $entry->rating_before,
                        'rating_after' => (int) $entry->rating_after,
                        'rating_delta' => (int) $entry->rating_after - (int) $entry->rating_before,
                        'created_at' => $entry->created_at?->toIso8601String(),
                    ])
                    ->all();

                return [$format => $entries];
            })
            ->all();

        return response()->json([
            'data' => [
                'summary' => $summary,
                'formats' => $formats,
                'ratings' => collect(User::RATING_FORMATS)
                    ->mapWithKeys(fn (string $format): array => [
                        $format => $user->ratingForFormat($format),
                    ])
                    ->all(),
                'rating_history' => $ratingHistory,
            ],
        ]);
    }

    public function store(StoreGameRequest $request)
    {
        $data = $request->validated();
        $user = $request->user();
        $opponent = User::query()->findOrFail($data['opponent_id']);

        $preferred = $data['preferred_color'] ?? 'random';

        if ($preferred === 'random') {
            $preferred = random_int(0, 1) === 1 ? 'white' : 'black';
        }

        $isRated = (bool) ($data['is_rated'] ?? false);
        $isTournamentGame = isset($data['tournament_id']);

        $game = $this->rankedGames->create([
            'white_player_id' => $preferred === 'white' ? $user->id : $opponent->id,
            'black_player_id' => $preferred === 'white' ? $opponent->id : $user->id,
            'tournament_id' => $data['tournament_id'] ?? null,
            'time_control' => $data['time_control'],
            'status' => 'pending',
            'is_rated' => $isRated && ! $isTournamentGame,
            'is_public' => $data['is_public'] ?? true,
        ]);

        return (new GameResource($game->load(['whitePlayer', 'blackPlayer', 'winner'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Game $game)
    {
        Gate::authorize('view', $game);

        $user = $request->user() ?? Auth::guard('sanctum')->user();

        return new GameResource($game->loadCount('moves')->load([
            'whitePlayer',
            'blackPlayer',
            'winner',
            'tournament',
            'moves.player',
            'ratingHistories' => fn ($query) => $query->where('user_id', $user?->id ?? 0),
        ]));
    }

    public function moves(Game $game)
    {
        Gate::authorize('view', $game);

        return MoveResource::collection($game->moves()->with('player')->get());
    }

    public function storeMove(MakeMoveRequest $request, Game $game)
    {
        Gate::authorize('update', $game);

        $data = $request->validated();
        $user = $request->user();

        if (! in_array($game->status, ['pending', 'in_progress'], true)) {
            throw ValidationException::withMessages([
                'game' => ['This game is not accepting moves.'],
            ]);
        }

        $isWhite = (int) $game->white_player_id === (int) $user->id;
        $isBlack = (int) $game->black_player_id === (int) $user->id;

        if (! $isWhite && ! $isBlack) {
            abort(403);
        }

        $number = ((int) $game->moves()->max('number')) + 1;
        $whiteToMove = $number % 2 === 1;

        if ($isWhite !== $whiteToMove) {
            throw ValidationException::withMessages([
                'move' => ['It is not your turn.'],
            ]);
        }

        if ($game->status === 'pending') {
            $game->update([
                'status' => 'in_progress',
                'started_at' => now(),
            ]);
        }

        $move = $game->moves()->create([
            'player_id' => $user->id,
            'number' => $number,
            'from_square' => $data['from'],
            'to_square' => $data['to'],
            'path' => $data['path'] ?? null,
            'captured_squares' => null,
            'is_promotion' => false,
        ]);

        return (new MoveResource($move->load('player')))
            ->response()
            ->setStatusCode(201);
    }

    public function action(GameActionRequest $request, Game $game)
    {
        Gate::authorize('update', $game);

        $data = $request->validated();
        $user = $request->user();
        $isWhite = (int) $game->white_player_id === (int) $user->id;

        if (! $isWhite && (int) $game->black_player_id !== (int) $user->id) {
            abort(403);
        }

        if ($data['action'] === 'offer_draw' || $data['action'] === 'decline_draw') {
            return response()->json(['message' => 'Draw offer updated.']);
        }

        if (in_array($game->status, ['finished', 'aborted'], true)) {
            throw ValidationException::withMessages([
                'game' => ['This game is already over.'],
            ]);
        }

        $game = match ($data['action']) {
            'resign' => $this->settlements->finish($game, $isWhite ? 'black' : 'white', 'resign'),
            'accept_draw' => $this->settlements->finish($game, 'draw', 'agreement'),
            'abort' => $this->settlements->abort($game),
            default => $game,
        };

        return new GameResource($game->fresh()->load([
            'whitePlayer',
            'blackPlayer',
            'winner',
            'tournament',
        ]));
    }
}
