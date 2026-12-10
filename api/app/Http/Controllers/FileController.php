<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Handles the binary part of the Lab06 uploads. Files are stored on the public
 * disk with a random name; the database only keeps the public URL.
 */
class FileController extends Controller
{
    public function uploadUserPhoto(Request $request)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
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
            'cardfaces.*' => ['image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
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

        Storage::disk('public')->delete($relative);

        return response()->noContent();
    }
}
