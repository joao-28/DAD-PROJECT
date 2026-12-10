<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishGameRequest;
use App\Http\Requests\StoreInternalGameRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Services\GameSettlementService;

/**
 * Internal endpoints called by the WebSocket service. The Node server owns the
 * live match, while Laravel persists the game and applies its consequences.
 * Protected by the `internal` middleware.
 */
class InternalGameController extends Controller
{
    public function store(StoreInternalGameRequest $request)
    {
        $data = $request->validated();

        $game = Game::query()->create([
            'white_player_id' => $data['white_player_id'],
            'black_player_id' => $data['black_player_id'],
            'tournament_id' => null,
            'time_control' => $data['time_control'],
            'status' => 'pending',
            'is_rated' => $data['is_rated'] ?? false,
            'is_public' => $data['is_public'] ?? true,
            'entry_fee' => 0,
            'prize' => 0,
        ]);

        return (new GameResource($game->load(['whitePlayer', 'blackPlayer', 'winner'])))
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
}
