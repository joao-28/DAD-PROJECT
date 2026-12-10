<?php

use App\Models\BoardTheme;
use App\Models\CardFace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('a user can create a board theme with uploaded faces', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->post('/api/board-themes', [
        'name' => 'Clássico',
        'description' => 'Tema de teste',
        'visibility' => 'private',
        'faces' => [
            ['role' => 'light_square', 'image' => UploadedFile::fake()->image('light.png')],
            ['role' => 'dark_square', 'image' => UploadedFile::fake()->image('dark.png')],
            ['role' => 'white_piece', 'image' => UploadedFile::fake()->image('white.png')],
        ],
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.name', 'Clássico')
        ->assertJsonCount(3, 'data.faces');

    expect(BoardTheme::query()->count())->toBe(1)
        ->and(CardFace::query()->count())->toBe(3)
        ->and(BoardTheme::query()->first()->user_id)->toBe($user->id);
});

test('the theme list hides private themes from other players', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    BoardTheme::factory()->for($owner)->create();
    BoardTheme::factory()->public()->for($owner)->create();
    BoardTheme::factory()->global()->for($owner)->create();
    BoardTheme::factory()->for($other)->create();

    $this->actingAs($other, 'sanctum')
        ->getJson('/api/board-themes')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('a player cannot touch another players private theme', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $theme = BoardTheme::factory()->for($owner)->create();

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/board-themes/{$theme->id}")
        ->assertForbidden();

    $this->actingAs($other, 'sanctum')
        ->patchJson("/api/board-themes/{$theme->id}", [
            'name' => 'Roubado',
            'visibility' => 'public',
        ])
        ->assertForbidden();

    $this->actingAs($other, 'sanctum')
        ->deleteJson("/api/board-themes/{$theme->id}")
        ->assertForbidden();
});

test('an admin can see and update any theme', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $theme = BoardTheme::factory()->for($owner)->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/board-themes/{$theme->id}")
        ->assertOk();

    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/board-themes/{$theme->id}", [
            'name' => 'Revisto',
            'visibility' => 'public',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Revisto');
});

test('a user can upload a profile photo and save it', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $upload = $this->actingAs($user, 'sanctum')
        ->post('/api/files/userphoto', [
            'photo' => UploadedFile::fake()->image('avatar.png'),
        ])
        ->assertOk();

    $photoUrl = $upload->json('photo_url');

    expect($photoUrl)->toStartWith('/storage/photos/');

    $this->actingAs($user, 'sanctum')
        ->patchJson('/api/users/me', ['photo_url' => $photoUrl])
        ->assertOk()
        ->assertJsonPath('data.photo_url', $photoUrl);

    Storage::disk('public')->assertExists(str_replace('/storage/', '', $photoUrl));
});
