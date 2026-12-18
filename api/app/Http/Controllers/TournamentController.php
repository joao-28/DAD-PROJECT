<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTournamentRequest;
use App\Http\Requests\UpdateTournamentRequest;
use App\Http\Resources\TournamentParticipantResource;
use App\Http\Resources\TournamentResource;
use App\Models\PlatformSetting;
use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Services\TournamentService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TournamentController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request, TournamentService $service)
    {
        $service->finalizeExpiredArenas();

        $userId = $request->user('sanctum')?->id;

        $query = Tournament::query()
            ->withCount('participants')
            ->withExists([
                'participants as is_registered' => fn ($query) => $query->where('user_id', $userId),
            ])
            ->orderByDesc('starts_at');

        foreach (['status', 'format', 'time_control'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, (string) $request->string($filter));
            }
        }

        return TournamentResource::collection($query->paginate(20));
    }

    public function start(Tournament $tournament, TournamentService $service)
    {
        Gate::authorize('update', $tournament); // admins only

        $service->start($tournament);

        return $this->show($tournament, $service);
    }

    public function cancel(Tournament $tournament, TournamentService $service)
    {
        Gate::authorize('update', $tournament);

        $service->cancel($tournament);

        return $this->show($tournament, $service);
    }

    public function pair(Request $request, Tournament $tournament, TournamentService $service)
    {
        $service->finalizeExpiredArenas();

        $game = $service->pairArena($tournament, $request->user());

        return response()->json([
            'data' => [
                'game_id' => $game?->id,
                'waiting' => $game === null,
            ],
        ]);
    }

    public function store(StoreTournamentRequest $request)
    {
        Gate::authorize('create', Tournament::class);

        $data = $request->validated();
        $data['created_by'] = $request->user()->id;
        $data['status'] = $data['status'] ?? 'draft';
        $data['prize_pool'] = 0;

        if ($data['format'] === 'arena') {
            $startsAt = Carbon::parse($data['starts_at']);
            $data['ends_at'] = $startsAt->copy()->addMinutes((int) $data['duration_minutes']);
        }

        $tournament = Tournament::query()->create($data);

        return (new TournamentResource($tournament->load('creator')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Tournament $tournament, TournamentService $service)
    {
        $service->finalizeExpiredArenas();
        $tournament->refresh();

        $tournament->load([
            'participants.user',
            'creator',
            'games.whitePlayer',
            'games.blackPlayer',
            'games.winner',
        ])->loadCount('participants');

        return new TournamentResource($tournament);
    }

    public function update(UpdateTournamentRequest $request, Tournament $tournament)
    {
        Gate::authorize('update', $tournament);

        $data = $request->validated();

        $tournament->update($data);

        if ($tournament->format === 'arena' && $tournament->status !== 'running' && $tournament->starts_at !== null) {
            $duration = (int) ($tournament->duration_minutes ?? 60);
            $tournament->update(['ends_at' => $tournament->starts_at->copy()->addMinutes($duration)]);
        }

        return new TournamentResource($tournament->fresh(['creator'])->loadCount('participants'));
    }

    public function destroy(Tournament $tournament)
    {
        Gate::authorize('delete', $tournament);

        $locked = in_array($tournament->status, ['running', 'finished'], true)
                       || ($tournament->status !== 'cancelled' && $tournament->participants()->exists());

        if ($locked) {
            throw ValidationException::withMessages([
                'tournament' => ['Only cancelled or empty tournaments can be deleted.'],
            ]);
        }

        $tournament->delete();

        return response()->noContent();
    }

    public function register(Request $request, Tournament $tournament, TournamentService $service)
    {
        Gate::authorize('register', $tournament);

        $service->finalizeExpiredArenas();
        $tournament->refresh();

        $user = $request->user();
        $arenaRunning = $tournament->format === 'arena' && $tournament->status === 'running';

        if ($tournament->status !== 'registration' && ! $arenaRunning) {
            throw ValidationException::withMessages([
                'tournament' => ['Registration is not open for this tournament.'],
            ]);
        }

        if ($arenaRunning && ($tournament->ends_at === null || $tournament->ends_at->isPast())) {
            throw ValidationException::withMessages([
                'tournament' => ['This arena has already ended.'],
            ]);
        }

        if (! $arenaRunning && $tournament->starts_at !== null && $tournament->starts_at->isPast()) {
            throw ValidationException::withMessages([
                'tournament' => ['This tournament has already started.'],
            ]);
        }

        if ($tournament->participants()->count() >= $tournament->max_players) {
            throw ValidationException::withMessages([
                'tournament' => ['This tournament is full.'],
            ]);
        }

        if ($tournament->min_rating !== null && $user->ratingForFormat((string) $tournament->time_control) < $tournament->min_rating) {
            throw ValidationException::withMessages([
                'tournament' => ['Your rating is below the minimum for this tournament.'],
            ]);
        }

        if ($tournament->max_rating !== null && $user->ratingForFormat((string) $tournament->time_control) > $tournament->max_rating) {
            throw ValidationException::withMessages([
                'tournament' => ['Your rating is above the maximum for this tournament.'],
            ]);
        }

        if ($tournament->participants()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'tournament' => ['You are already registered for this tournament.'],
            ]);
        }

        $participant = DB::transaction(function () use ($tournament, $user): TournamentParticipant {
            if ($tournament->entry_fee > 0) {
                $this->wallets->debit(
                    $user,
                    (int) $tournament->entry_fee,
                    'entry_fee',
                    'Tournament entry fee',
                    ['tournament_id' => $tournament->id],
                );
            }

            $participant = $tournament->participants()->create([
                'user_id' => $user->id,
                'seed' => $tournament->participants()->count() + 1,
                'status' => 'registered',
                'prize' => 0,
                'registered_at' => now(),
            ]);

            $tournament->increment('prize_pool', $this->netEntryContribution($tournament));

            return $participant;
        });

        return (new TournamentParticipantResource($participant->load(['user', 'tournament'])))
            ->response()
            ->setStatusCode(201);
    }

    public function unregister(Request $request, Tournament $tournament)
    {
        $user = $request->user();
        $participant = $tournament->participants()->where('user_id', $user->id)->first();

        if ($participant === null) {
            abort(404, 'You are not registered for this tournament.');
        }

        if ($tournament->status !== 'registration') {
            throw ValidationException::withMessages([
                'tournament' => ['You can no longer leave this tournament.'],
            ]);
        }

        DB::transaction(function () use ($tournament, $participant, $user): void {
            if ($tournament->entry_fee > 0) {
                $this->wallets->credit(
                    $user,
                    (int) $tournament->entry_fee,
                    'refund',
                    'Tournament entry fee refund',
                    ['tournament_id' => $tournament->id],
                );
            }

            $participant->delete();

            $tournament->update([
                'prize_pool' => max(0, (int) $tournament->prize_pool - $this->netEntryContribution($tournament)),
            ]);
        });

        return response()->noContent();
    }

    /**
     * The platform keeps the configured rake, so only the remaining amount
     * reaches the prize pool.
     */
    private function netEntryContribution(Tournament $tournament): int
    {
        $rake = (float) PlatformSetting::current()->tournament_rake_percent;

        return (int) floor((int) $tournament->entry_fee * (100 - $rake) / 100);
    }
}
