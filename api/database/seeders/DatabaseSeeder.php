<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * This seeder intentionally avoids model factories: the production image is
     * built with `composer install --no-dev`, so fakerphp/faker (used by
     * `fake()` inside UserFactory) is not available. The data is explicit and
     * idempotent so the seeder can be executed more than once.
     */
    public function run(): void
    {
        $users = [
            ['name' => 'Test User', 'email' => 'test@example.com'],
            ['name' => 'Ana Silva', 'email' => 'ana.silva@example.com'],
            ['name' => 'Bruno Costa', 'email' => 'bruno.costa@example.com'],
            ['name' => 'Carla Ferreira', 'email' => 'carla.ferreira@example.com'],
            ['name' => 'Diogo Santos', 'email' => 'diogo.santos@example.com'],
            ['name' => 'Elena Rodrigues', 'email' => 'elena.rodrigues@example.com'],
            ['name' => 'Filipe Almeida', 'email' => 'filipe.almeida@example.com'],
            ['name' => 'Gabriela Pinto', 'email' => 'gabriela.pinto@example.com'],
            ['name' => 'Hugo Marques', 'email' => 'hugo.marques@example.com'],
            ['name' => 'Ines Carvalho', 'email' => 'ines.carvalho@example.com'],
            ['name' => 'Joao Pereira', 'email' => 'joao.pereira@example.com'],
        ];

        foreach ($users as $user) {
            User::firstOrCreate(
                ['email' => $user['email']],
                ['name' => $user['name'], 'password' => 'password'],
            );
        }
    }
}
