<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBoardThemeRequest;
use App\Http\Resources\BoardThemeResource;
use App\Models\BoardTheme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class BoardThemeController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', BoardTheme::class);

        $user = $request->user();

        $query = BoardTheme::query()
            ->with(['user', 'faces'])
            ->withCount('faces')
            ->latest('id');

        if ($request->boolean('mine')) {
            $query->where('user_id', $user->id);
        } else {
            $query->where(function ($query) use ($user): void {
                $query->where('is_global', true)
                    ->orWhere('visibility', 'public')
                    ->orWhere('user_id', $user->id);
            });
        }

        return BoardThemeResource::collection($query->get());
    }

    public function store(StoreBoardThemeRequest $request)
    {
        Gate::authorize('create', BoardTheme::class);

        $data = $request->safe()->only(['name', 'description', 'visibility']);

        $theme = BoardTheme::query()->create([
            ...$data,
            'user_id' => $request->user()->id,
        ]);

        $this->storeFaces($request, $theme);

        return (new BoardThemeResource($theme->load(['user', 'faces'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(BoardTheme $boardTheme)
    {
        Gate::authorize('view', $boardTheme);

        return new BoardThemeResource($boardTheme->load(['user', 'faces']));
    }

    public function update(StoreBoardThemeRequest $request, BoardTheme $boardTheme)
    {
        Gate::authorize('update', $boardTheme);

        $boardTheme->update(
            $request->safe()->only(['name', 'description', 'visibility']),
        );

        // Replacing the images is easier to reason about than a partial diff.
        if ($request->has('faces')) {
            $this->deleteFaceFiles($boardTheme);
            $boardTheme->faces()->delete();
            $this->storeFaces($request, $boardTheme);
        }

        return new BoardThemeResource($boardTheme->fresh(['user', 'faces']));
    }

    public function destroy(BoardTheme $boardTheme)
    {
        Gate::authorize('delete', $boardTheme);

        $this->deleteFaceFiles($boardTheme);
        $boardTheme->delete();

        return response()->noContent();
    }

    private function storeFaces(Request $request, BoardTheme $theme): void
    {
        foreach (array_keys((array) $request->input('faces', [])) as $index) {
            $file = $request->file("faces.{$index}.image");

            if ($file === null) {
                continue;
            }

            $path = $file->store('themes', 'public');

            $theme->faces()->create([
                'face_image_url' => '/storage/'.$path,
                'role' => $request->input("faces.{$index}.role"),
                'position' => (int) $index,
            ]);
        }
    }

    private function deleteFaceFiles(BoardTheme $theme): void
    {
        foreach ($theme->faces as $face) {
            if (! str_starts_with($face->face_image_url, '/storage/')) {
                continue;
            }

            $relative = substr($face->face_image_url, strlen('/storage/'));

            if (! str_contains($relative, '..')) {
                Storage::disk('public')->delete($relative);
            }
        }
    }
}
