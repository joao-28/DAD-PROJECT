<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        $query = User::query()->with('wallet')->latest('id');

        if ($request->filled('role')) {
            $query->where('role', (string) $request->string('role'));
        }

        if ($request->filled('search')) {
            $term = (string) $request->string('search');

            $query->where(function ($query) use ($term): void {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%");
            });
        }

        return UserResource::collection($query->paginate(20));
    }

    public function store(StoreUserRequest $request)
    {
        Gate::authorize('create', User::class);

        $user = User::query()->create($request->validated());
        $user->refresh();
        $user->wallet()->create(['balance' => 0]);

        return (new UserResource($user->load('wallet')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(User $user)
    {
        Gate::authorize('view', $user);

        return new UserResource($user->load('wallet'));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        Gate::authorize('update', $user);

        $user->update($request->validated());

        return new UserResource($user->fresh('wallet'));
    }

    public function destroy(User $user)
    {
        Gate::authorize('delete', $user);

        $user->delete();

        return response()->noContent();
    }

    public function ban(Request $request, User $user)
    {
        Gate::authorize('ban', $user);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $user->update([
            'banned_at' => now(),
            'ban_reason' => $data['reason'] ?? null,
        ]);

        $user->tokens()->delete();

        return new UserResource($user->fresh('wallet'));
    }

    public function unban(User $user)
    {
        Gate::authorize('ban', $user);

        $user->update([
            'banned_at' => null,
            'ban_reason' => null,
        ]);

        return new UserResource($user->fresh('wallet'));
    }

    public function patchPhotoURL(Request $request, User $user)
    {
        Gate::authorize('update', $user);

        $data = $request->validate([
            'photo_url' => [
                'nullable',
                'string',
                'max:2048',
                'regex:#^/storage/photos/[A-Za-z0-9._-]+$#',
            ],
        ]);

        $user->update($data);

        return new UserResource($user->fresh('wallet'));
    }
}
