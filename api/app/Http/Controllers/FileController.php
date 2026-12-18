<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Handles the binary part of the Lab06 uploads. Files are stored on the public
 * disk with a random name; the database only keeps the public URL.
 */
class FileController extends Controller
{
    private const IMAGE_RULES = [
        'image',
        'mimetypes:image/jpeg,image/png,image/gif,image/webp',
        'max:2048',
        'dimensions:max_width=4096,max_height=4096',
    ];

    public function uploadUserPhoto(Request $request)
    {
        $request->validate([
            'photo' => ['required', ...self::IMAGE_RULES],
        ]);

        $path = $request->file('photo')->store('photos', 'public');

        return response()->json([
            'photo_url' => '/storage/'.$path,
        ]);
    }

    public function uploadCardFaces(Request $request)
    {
        $request->validate([
            'cardfaces' => ['required'],
            'cardfaces.*' => self::IMAGE_RULES,
        ]);

        $files = is_array($request->file('cardfaces'))
            ? $request->file('cardfaces')
            : [$request->file('cardfaces')];

        $uploaded = [];

        foreach ($files as $file) {
            $path = $file->store('themes', 'public');
            $uploaded[] = ['cardface_url' => '/storage/'.$path];
        }

        return response()->json(['files' => $uploaded]);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:2048']]);

        $relative = str_starts_with($data['path'], '/storage/')
            ? substr($data['path'], strlen('/storage/'))
            : $data['path'];

        // Never allow traversal outside the public disk.
        if (str_contains($relative, '..')) {
            abort(422);
        }

        $user = $request->user();

        if ($user === null || ! $this->ownsFile($user, $relative)) {
            abort(403);
        }

        Storage::disk('public')->delete($relative);

        return response()->noContent();
    }

    /**
     * A player may only delete the profile photo or a theme image they own.
     * Admins keep the ability to clean up orphaned files.
     */
    private function ownsFile(User $user, string $relative): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        if (str_starts_with($relative, 'photos/')) {
            $expected = '/storage/'.$relative;

            return $user->photo_url === $expected;
        }

        return $user->boardThemes()
            ->whereHas('faces', fn ($query) => $query->where('face_image_url', '/storage/'.$relative))
            ->exists();
    }
}
