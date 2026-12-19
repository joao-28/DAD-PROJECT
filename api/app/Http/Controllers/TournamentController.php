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
        $service->syncArenas();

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
        $service->syncArenas();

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
        } else {
            $data['duration_minutes'] = null;
            $data['ends_at'] = null;
        }

        $tournament = Tournament::query()->create($data);

        return (new TournamentResource($tournament->load('creator')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Tournament $tournament, TournamentService $service)
    {
        $service->syncArenas();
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
        unset($data['status']);

        $tournament->update($data);
        $tournament->refresh();

        if ($tournament->format === 'arena') {
            if (in_array($tournament->status, ['draft', 'registration'], true) && $tournament->starts_at !== null) {
                $duration = (int) ($tournament->duration_minutes ?? 60);
                $tournament->update(['ends_at' => $tournament->starts_at->copy()->addMinutes($duration)]);
            }
        } else {
            $tournament->update(['duration_minutes' => null, 'ends_at' => null]);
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

        $service->syncArenas();

        $user = $request->user();
        $rake = (float) PlatformSetting::current()->tournament_rake_percent;

        $participant = DB::transaction(function () use ($tournament, $user, $rake): TournamentParticipant {
            $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);
            $arenaRegistration = $locked->format === 'arena' && $locked->status === 'registration';
            $arenaRunning = $locked->format === 'arena' && $locked->status === 'running';

            if ($locked->status !== 'registration' && ! $arenaRunning) {
                throw ValidationException::withMessages([
                    'tournament' => ['Registration is not open for this tournament.'],
                ]);
            }

            if ($arenaRunning && ($locked->ends_at === null || $locked->ends_at->isPast())) {
                throw ValidationException::withMessages([
                    'tournament' => ['This arena has already ended.'],
                ]);
            }

            if (
                ! $arenaRegistration
                && ! $arenaRunning
                && $locked->starts_at !== null
                && $locked->starts_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'tournament' => ['This tournament has already started.'],
                ]);
            }

            if ($locked->participants()->count() >= $locked->max_players) {
                throw ValidationException::withMessages([
                    'tournament' => ['This tournament is full.'],
                ]);
            }

            $rating = $user->ratingForFormat((string) $locked->time_control);

            if ($locked->min_rating !== null && $rating < $locked->min_rating) {
                throw ValidationException::withMessages([
                    'tournament' => ['Your rating is below the minimum for this tournament.'],
                ]);
            }

            if ($locked->max_rating !== null && $rating > $locked->max_rating) {
                throw ValidationException::withMessages([
                    'tournament' => ['Your rating is above the maximum for this tournament.'],
                ]);
            }

            if ($locked->participants()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'tournament' => ['You are already registered for this tournament.'],
                ]);
            }

            $entryFee = (int) $locked->entry_fee;

            if ($entryFee > 0) {
                $this->wallets->debit(
                    $user,
                    $entryFee,
                    'entry_fee',
                    'Tournament entry fee',
                    ['tournament_id' => $locked->id],
                );
            }

            $contribution = (int) floor($entryFee * (100 - $rake) / 100);

            $participant = $locked->participants()->create([
                'user_id' => $user->id,
                'seed' => ((int) $locked->participants()->max('seed')) + 1,
                'status' => 'registered',
                'prize' => 0,
                'entry_fee_paid' => $entryFee,
                'prize_pool_contribution' => $contribution,
                'registered_at' => now(),
            ]);

            $locked->increment('prize_pool', $contribution);

            return $participant;
        });

        $service->syncArenas();

        return (new TournamentParticipantResource($participant->load(['user', 'tournament'])))
            ->response()
            ->setStatusCode(201);
    }

    public function unregister(Request $request, Tournament $tournament)
    {
        $user = $request->user();

        DB::transaction(function () use ($tournament, $user): void {
            $locked = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);
            $participant = $locked->participants()->where('user_id', $user->id)->first();

            if ($participant === null) {
                abort(404, 'You are not registered for this tournament.');
            }

            if ($locked->status !== 'registration') {
                throw ValidationException::withMessages([
                    'tournament' => ['You can no longer leave this tournament.'],
                ]);
            }

            $refund = (int) $participant->entry_fee_paid;

            if ($refund > 0) {
                $this->wallets->credit(
                    $user,
                    $refund,
                    'refund',
                    'Tournament entry fee refund',
                    ['tournament_id' => $locked->id],
                );
            }

            $contribution = (int) $participant->prize_pool_contribution;

            $participant->delete();

            $locked->update([
                'prize_pool' => max(0, (int) $locked->prize_pool - $contribution),
            ]);
        });

        return response()->noContent();
    }
}
