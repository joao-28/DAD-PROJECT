<?php

use App\Models\BoardTheme;
use App\Models\CardFace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('login is rate limited after five attempts for the same email', function () {
    User::factory()->create(['email' => 'target@example.com']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/login', [
            'email' => 'target@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/login', [
        'email' => 'target@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(429);
});

test('a player cannot delete another players profile photo', function () {
    Storage::fake('public');

    $owner = User::factory()->create();
    $other = User::factory()->create();

    Storage::disk('public')->put('photos/avatar.png', 'image');

    $owner->update(['photo_url' => '/storage/photos/avatar.png']);

    $this->actingAs($other, 'sanctum')
        ->deleteJson('/api/files/file', ['path' => '/storage/photos/avatar.png'])
        ->assertForbidden();

    $this->actingAs($owner, 'sanctum')
        ->deleteJson('/api/files/file', ['path' => '/storage/photos/avatar.png'])
        ->assertNoContent();

    Storage::disk('public')->assertMissing('photos/avatar.png');
});

test('a player cannot delete another players theme image', function () {
    Storage::fake('public');

    $owner = User::factory()->create();
    $other = User::factory()->create();
    $theme = BoardTheme::factory()->for($owner)->create();

    CardFace::factory()->for($theme)->create([
        'face_image_url' => '/storage/themes/face.png',
    ]);

    Storage::disk('public')->put('themes/face.png', 'image');

    $this->actingAs($other, 'sanctum')
        ->deleteJson('/api/files/file', ['path' => '/storage/themes/face.png'])
        ->assertForbidden();

    $this->actingAs($owner, 'sanctum')
        ->deleteJson('/api/files/file', ['path' => '/storage/themes/face.png'])
        ->assertNoContent();
});

test('uploads reject files that are not images', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->post('/api/files/userphoto', [
            'photo' => UploadedFile::fake()->create('malware.php', 10, 'application/x-php'),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');
});
