<?php

namespace App\Http\Controllers;

use App\Http\Requests\GameActionRequest;
use App\Http\Requests\MakeMoveRequest;
use App\Http\Requests\StoreGameRequest;
use App\Http\Resources\GameResource;
use App\Http\Resources\MoveResource;
use App\Models\Game;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\GameSettlementService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly GameSettlementService $settlements,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Game::query()
            ->with(['whitePlayer', 'blackPlayer', 'winner'])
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

    public function store(StoreGameRequest $request)
    {
        $data = $request->validated();
        $user = $request->user();
        $opponent = User::query()->findOrFail($data['opponent_id']);
        $settings = PlatformSetting::current();

        $preferred = $data['preferred_color'] ?? 'random';

        if ($preferred === 'random') {
            $preferred = random_int(0, 1) === 1 ? 'white' : 'black';
        }

        $isRated = (bool) ($data['is_rated'] ?? false);
        $isTournamentGame = isset($data['tournament_id']);
        $entryFee = $isRated && ! $isTournamentGame ? (int) $settings->ranked_entry_fee : 0;

        $game = DB::transaction(function () use ($data, $user, $opponent, $preferred, $isRated, $isTournamentGame, $entryFee): Game {
            $game = Game::query()->create([
                'white_player_id' => $preferred === 'white' ? $user->id : $opponent->id,
                'black_player_id' => $preferred === 'white' ? $opponent->id : $user->id,
                'tournament_id' => $data['tournament_id'] ?? null,
                'time_control' => $data['time_control'],
                'status' => 'pending',
                'is_rated' => $isRated && ! $isTournamentGame,
                'is_public' => $data['is_public'] ?? true,
                'entry_fee' => $entryFee,
                'prize' => $isRated && ! $isTournamentGame ? $entryFee * 2 : 0,
            ]);

            if ($entryFee > 0) {
                $this->wallets->debit($user, $entryFee, 'entry_fee', 'Ranked entry fee', ['game_id' => $game->id]);
                $this->wallets->debit($opponent, $entryFee, 'entry_fee', 'Ranked entry fee', ['game_id' => $game->id]);
            }

            return $game;
        });

        return (new GameResource($game->load(['whitePlayer', 'blackPlayer', 'winner'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Game $game)
    {
        Gate::authorize('view', $game);

        return new GameResource($game->load([
            'whitePlayer',
            'blackPlayer',
            'winner',
            'tournament',
            'moves.player',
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
