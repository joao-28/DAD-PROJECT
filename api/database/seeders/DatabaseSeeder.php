<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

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
            ['name' => 'Test User', 'email' => 'test@example.com', 'role' => 'admin'],
            ['name' => 'Ana Silva', 'email' => 'ana.silva@example.com', 'role' => 'player'],
            ['name' => 'Bruno Costa', 'email' => 'bruno.costa@example.com', 'role' => 'player'],
            ['name' => 'Carla Ferreira', 'email' => 'carla.ferreira@example.com', 'role' => 'player'],
            ['name' => 'Diogo Santos', 'email' => 'diogo.santos@example.com', 'role' => 'player'],
            ['name' => 'Elena Rodrigues', 'email' => 'elena.rodrigues@example.com', 'role' => 'player'],
            ['name' => 'Filipe Almeida', 'email' => 'filipe.almeida@example.com', 'role' => 'player'],
            ['name' => 'Gabriela Pinto', 'email' => 'gabriela.pinto@example.com', 'role' => 'player'],
            ['name' => 'Hugo Marques', 'email' => 'hugo.marques@example.com', 'role' => 'player'],
            ['name' => 'Ines Carvalho', 'email' => 'ines.carvalho@example.com', 'role' => 'player'],
            ['name' => 'Joao Pereira', 'email' => 'joao.pereira@example.com', 'role' => 'player'],
        ];

        foreach ($users as $user) {
            User::firstOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => $user['role'] === 'admin' ? 'admin' : 'password',
                    'role' => $user['role'],
                ],
            );
        }

        // Keep the demo account usable as the platform administrator on existing volumes.
        User::where('email', 'test@example.com')->update([
            'role' => 'admin',
            'password' => Hash::make('admin'),
        ]);

        $this->call(DomainSeeder::class);
        $this->call(DemoActivitySeeder::class);
        $this->call(ShopSeeder::class);
    }
}
