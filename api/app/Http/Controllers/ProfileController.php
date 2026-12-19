<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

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
        $currentPassword = $data['current_password'] ?? null;
        $changingPassword = array_key_exists('password', $data);

        unset($data['current_password'], $data['password_confirmation']);

        if (
            $changingPassword
            && (! is_string($currentPassword)
                || ! Hash::check($currentPassword, $user->password))
        ) {
            throw ValidationException::withMessages([
                'current_password' => ['A palavra-passe atual não está correta.'],
            ]);
        }

        $previousPhoto = $user->photo_url;

        $user->update($data);

        if ($changingPassword) {
            $currentToken = $user->currentAccessToken();

            if ($currentToken instanceof PersonalAccessToken) {
                $user->tokens()
                    ->whereKeyNot($currentToken->getKey())
                    ->delete();
            }
        }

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
