<?php

namespace App\Http\Controllers;

use App\Http\Requests\AbortInternalGameRequest;
use App\Http\Requests\FinishGameRequest;
use App\Http\Requests\StoreInternalGameRequest;
use App\Http\Requests\StoreInternalMoveRequest;
use App\Http\Resources\GameResource;
use App\Http\Resources\MoveResource;
use App\Models\Game;
use App\Services\GameMoveHistoryService;
use App\Services\GameSettlementService;
use App\Services\RankedGameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class InternalGameController extends Controller
{
    public function __construct(
        private readonly RankedGameService $rankedGames,
    ) {}

    public function store(StoreInternalGameRequest $request): JsonResponse
    {
        $data = $request->validated();

        $game = $this->rankedGames->create([
            'external_id' => $data['external_id'] ?? null,
            'white_player_id' => $data['white_player_id'],
            'black_player_id' => $data['black_player_id'],
            'tournament_id' => null,
            'time_control' => $data['time_control'],
            'status' => 'pending',
            'is_rated' => $data['is_rated'] ?? false,
            'is_public' => $data['is_public'] ?? true,
        ]);

        return (new GameResource(
            $game->load(['whitePlayer', 'blackPlayer', 'winner']),
        ))
            ->response()
            ->setStatusCode($game->wasRecentlyCreated ? 201 : 200);
    }

    public function storeMove(
        StoreInternalMoveRequest $request,
        Game $game,
    ): JsonResponse {
        $data = $request->validated();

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

    public function finish(
        FinishGameRequest $request,
        Game $game,
        GameSettlementService $settlements,
        GameMoveHistoryService $history,
    ): GameResource {
        $data = $request->validated();

        $game = DB::transaction(function () use (
            $game,
            $data,
            $settlements,
            $history,
        ): Game {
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
        });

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

    public function abort(
        AbortInternalGameRequest $request,
        Game $game,
        GameSettlementService $settlements,
    ): GameResource {
        $data = $request->validated();

        $game = DB::transaction(function () use (
            $game,
            $data,
            $settlements,
        ): Game {
            $locked = Game::query()
                ->lockForUpdate()
                ->findOrFail($game->getKey());

            $alreadyEnded = in_array($locked->status, ['finished', 'aborted'], true);

            $locked = $settlements->abort($locked, $data['reason'] ?? null);

            if (! $alreadyEnded && isset($data['finished_at'])) {
                $locked->update([
                    'finished_at' => $data['finished_at'],
                ]);
            }

            return $locked;
        });

        return new GameResource(
            $game->loadCount('moves')->load([
                'whitePlayer',
                'blackPlayer',
                'winner',
                'tournament',
            ]),
        );
    }

    public function show(Game $game): GameResource
    {
        return new GameResource($game->load([
            'whitePlayer',
            'blackPlayer',
            'tournament',
        ]));
    }
}
