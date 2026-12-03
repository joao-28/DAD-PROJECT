<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishGameRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Services\GameSettlementService;

/**
 * Internal endpoint called by the WebSocket service when the authoritative
 * rules engine ends a game. Protected by the `internal` middleware.
 */
class InternalGameController extends Controller
{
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
