<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishGameRequest;
use App\Http\Requests\StoreInternalGameRequest;
use App\Http\Requests\StoreInternalMoveRequest;
use App\Http\Resources\GameResource;
use App\Http\Resources\MoveResource;
use App\Models\Game;
use App\Services\GameSettlementService;
use App\Services\RankedGameService;

/**
 * Internal endpoints called by the WebSocket service. The Node server owns the
 * live match, while Laravel persists the game and applies its consequences.
 * Protected by the `internal` middleware.
 */
class InternalGameController extends Controller
{
    public function __construct(
        private readonly RankedGameService $rankedGames,
    ) {}

    public function store(StoreInternalGameRequest $request)
    {
        $data = $request->validated();

        $game = $this->rankedGames->create([
            'white_player_id' => $data['white_player_id'],
            'black_player_id' => $data['black_player_id'],
            'tournament_id' => null,
            'time_control' => $data['time_control'],
            'status' => 'pending',
            'is_rated' => $data['is_rated'] ?? false,
            'is_public' => $data['is_public'] ?? true,
        ]);

        return (new GameResource($game->load(['whitePlayer', 'blackPlayer', 'winner'])))
            ->response()
            ->setStatusCode(201);
    }

    public function storeMove(StoreInternalMoveRequest $request, Game $game)
    {
        $data = $request->validated();

        // The Node engine may retry after a network hiccup; the unique
        // (game_id, number) pair keeps the replay idempotent.
        $move = $game->moves()->updateOrCreate(
            ['number' => $data['number']],
            [
                'player_id' => $data['player_id'],
                'from_square' => $data['from'],
                'to_square' => $data['to'],
                'path' => $data['path'],
                'captured_squares' => $data['captured'] ?? [],
                'is_promotion' => $data['is_promotion'] ?? false,
            ],
        );

        return (new MoveResource($move))
            ->response()
            ->setStatusCode(201);
    }

    public function finish(FinishGameRequest $request, Game $game, GameSettlementService $settlements)
    {
        $data = $request->validated();

        if ($game->started_at === null && isset($data['started_at'])) {
            $game->update(['started_at' => $data['started_at']]);
        }

        $game = $settlements->finish($game, $data['result'], $data['reason'] ?? null);

        return new GameResource($game->load([
            'whitePlayer',
            'blackPlayer',
            'winner',
            'tournament',
        ]));
    }

    public function show(Game $game)
    {
        return new GameResource($game->load(['whitePlayer', 'blackPlayer', 'tournament']));
    }
}
