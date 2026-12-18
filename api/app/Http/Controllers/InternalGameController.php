<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishGameRequest;
use App\Http\Requests\StoreInternalGameRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Services\GameMoveHistoryService;
use App\Services\GameSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class InternalGameController extends Controller
{
    public function store(StoreInternalGameRequest $request): JsonResponse
    {
        $data = $request->validated();

        $attributes = [
            'white_player_id' => $data['white_player_id'],
            'black_player_id' => $data['black_player_id'],
            'tournament_id' => null,
            'time_control' => $data['time_control'],
            'status' => 'pending',
            'is_rated' => false,
            'is_public' => $data['is_public'] ?? true,
            'entry_fee' => 0,
            'prize' => 0,
        ];

        $game = isset($data['external_id'])
            ? Game::query()->firstOrCreate(
                ['external_id' => $data['external_id']],
                $attributes,
            )
            : Game::query()->create($attributes);

        foreach ([
            'white_player_id',
            'black_player_id',
            'time_control',
            'is_public',
        ] as $field) {
            abort_if(
                $game->getAttribute($field) != $attributes[$field],
                409,
                'This reference belongs to a different game.',
            );
        }

        return (
            new GameResource(
                $game->load(['whitePlayer', 'blackPlayer', 'winner']),
            )
        )
            ->response()
            ->setStatusCode($game->wasRecentlyCreated ? 201 : 200);
    }

    public function finish(
        FinishGameRequest $request,
        Game $game,
        GameSettlementService $settlements,
        GameMoveHistoryService $history,
    ): GameResource {
        $data = $request->validated();

        $game = DB::transaction(
            function () use ($game, $data, $settlements, $history): Game {
                $locked = Game::query()
                    ->lockForUpdate()
                    ->findOrFail($game->getKey());

                abort_if(
                    $locked->status === 'aborted',
                    409,
                    'This game was aborted.',
                );

                abort_if(
                    $locked->status === 'finished'
                        && $locked->result !== $data['result'],
                    409,
                    'This game already has a different result.',
                );

                if (array_key_exists('moves', $data)) {
                    $history->store($locked, $data['moves']);

                    if ($locked->history_saved_at === null) {
                        $locked->update([
                            'history_saved_at' => now(),
                        ]);
                    }
                }

                if (
                    $locked->started_at === null
                    && isset($data['started_at'])
                ) {
                    $locked->update([
                        'started_at' => $data['started_at'],
                    ]);
                }

                $alreadyFinished = $locked->status === 'finished';

                $locked = $settlements->finish(
                    $locked,
                    $data['result'],
                    $data['reason'] ?? null,
                );

                if (! $alreadyFinished && isset($data['finished_at'])) {
                    $locked->update([
                        'finished_at' => $data['finished_at'],
                    ]);
                }

                return $locked;
            },
        );

        return new GameResource(
            $game->loadCount('moves')->load([
                'whitePlayer',
                'blackPlayer',
                'winner',
                'tournament',
                'moves.player',
            ]),
        );
    }
}