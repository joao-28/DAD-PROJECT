<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return UserResource::make($request->user()->load('wallet'));
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();
        $previousPhoto = $user->photo_url;

        $user->update($data);

        if (
            array_key_exists('photo_url', $data)
            && $previousPhoto !== null
            && $previousPhoto !== $data['photo_url']
        ) {
            $this->deletePhoto($previousPhoto);
        }

        return UserResource::make($user->fresh('wallet'));
    }

    private function deletePhoto(string $photoUrl): void
    {
        if (! str_starts_with($photoUrl, '/storage/photos/')) {
            return;
        }

        $relative = substr($photoUrl, strlen('/storage/'));

        if (! str_contains($relative, '..')) {
            Storage::disk('public')->delete($relative);
        }
    }
}
