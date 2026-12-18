<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCardFaceRequest;
use App\Http\Resources\CardFaceResource;
use App\Models\BoardTheme;
use App\Models\CardFace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CardFaceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $query = CardFace::query()
            ->with('boardTheme')
            ->whereHas('boardTheme', function ($query) use ($user): void {
                $query->where('is_global', true)
                    ->orWhere('visibility', 'public')
                    ->orWhere('user_id', $user?->id);
            })
            ->orderBy('position');

        if ($request->filled('board_theme_id')) {
            $query->where('board_theme_id', $request->integer('board_theme_id'));
        }

        return CardFaceResource::collection($query->get());
    }

    public function store(StoreCardFaceRequest $request)
    {
        $theme = BoardTheme::query()->findOrFail($request->integer('board_theme_id'));

        Gate::authorize('update', $theme);

        $face = $theme->faces()->create($request->validated());

        return (new CardFaceResource($face))
            ->response()
            ->setStatusCode(201);
    }

    public function show(CardFace $cardFace)
    {
        Gate::authorize('view', $cardFace);

        return new CardFaceResource($cardFace->load('boardTheme'));
    }

    public function update(StoreCardFaceRequest $request, CardFace $cardFace)
    {
        Gate::authorize('update', $cardFace);

        $cardFace->update($request->safe()->only(['face_image_url', 'role', 'position']));

        return new CardFaceResource($cardFace);
    }

    public function destroy(CardFace $cardFace)
    {
        Gate::authorize('delete', $cardFace);

        $cardFace->delete();

        return response()->noContent();
    }
}
