<?php

namespace Database\Seeders;

use App\Models\ShopItem;
use Illuminate\Database\Seeder;

/**
 * Catalog of pre-generated cosmetics. The seeder is idempotent and can run on
 * existing databases without touching user-created board themes.
 */
class ShopSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            [
                'type' => 'theme',
                'key' => 'theme-forest',
                'name' => 'Floresta',
                'description' => 'O verde clássico da plataforma, com casas suaves.',
                'price' => 0,
                'config' => [
                    'light_square' => '#E8F2D8',
                    'dark_square' => '#5F8F45',
                    'frame' => '#2F4A22',
                ],
                'sort' => 10,
            ],
            [
                'type' => 'theme',
                'key' => 'theme-ocean',
                'name' => 'Oceano',
                'description' => 'Tons de azul para um tabuleiro fresco.',
                'price' => 120,
                'config' => [
                    'light_square' => '#DFF1F7',
                    'dark_square' => '#3F7C99',
                    'frame' => '#1F4A5C',
                ],
                'sort' => 20,
            ],
            [
                'type' => 'theme',
                'key' => 'theme-sunset',
                'name' => 'Pôr do sol',
                'description' => 'Casas quentes em tons de areia e terracota.',
                'price' => 150,
                'config' => [
                    'light_square' => '#FBE9D3',
                    'dark_square' => '#C26A4A',
                    'frame' => '#7A3E2C',
                ],
                'sort' => 30,
            ],
            [
                'type' => 'theme',
                'key' => 'theme-midnight',
                'name' => 'Meia-noite',
                'description' => 'Um tabuleiro elegante para jogar à noite.',
                'price' => 180,
                'config' => [
                    'light_square' => '#D7DCE8',
                    'dark_square' => '#4B587A',
                    'frame' => '#222B45',
                ],
                'sort' => 40,
            ],
            [
                'type' => 'pieces',
                'key' => 'pieces-basic',
                'name' => 'Peças básicas',
                'description' => 'As peças brancas e pretas originais, sem acabamento extra.',
                'price' => 0,
                'config' => [
                    'finish' => 'flat',
                    'white' => ['background' => '#F8FCF4', 'border' => '#B9CFA6', 'color' => '#1F2A1B'],
                    'black' => ['background' => '#26351F', 'border' => '#172012', 'color' => '#FFFFFF'],
                ],
                'sort' => 105,
            ],
            [
                'type' => 'pieces',
                'key' => 'pieces-classical',
                'name' => 'Peças clássicas',
                'description' => 'Peças em madeira e marfim com um ar tradicional.',
                'price' => 100,
                'config' => [
                    'asset' => 'classical',
                ],
                'sort' => 110,
            ],
            [
                'type' => 'pieces',
                'key' => 'pieces-crystal',
                'name' => 'Peças de cristal',
                'description' => 'Peças translúcidas com reflexos gelados.',
                'price' => 120,
                'config' => [
                    'asset' => 'crystal',
                ],
                'sort' => 120,
            ],
            [
                'type' => 'pieces',
                'key' => 'pieces-marble',
                'name' => 'Peças de mármore',
                'description' => 'Veios de mármore para um ar elegante.',
                'price' => 150,
                'config' => [
                    'asset' => 'marble',
                ],
                'sort' => 130,
            ],
            [
                'type' => 'pieces',
                'key' => 'pieces-royalty',
                'name' => 'Peças reais',
                'description' => 'Detalhes dourados inspirados na realeza.',
                'price' => 200,
                'config' => [
                    'asset' => 'royalty',
                ],
                'sort' => 140,
            ],
            [
                'type' => 'pieces',
                'key' => 'pieces-cyber',
                'name' => 'Peças cyberpunk',
                'description' => 'Néon e circuitos para jogos futuristas.',
                'price' => 220,
                'config' => [
                    'asset' => 'cyber',
                ],
                'sort' => 150,
            ],
            [
                'type' => 'king',
                'key' => 'king-original',
                'name' => 'Coroa original',
                'description' => 'A coroa original das damas.',
                'price' => 0,
                'config' => [
                    'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64"><path d="M 10 44 L 7 22 L 21 32 L 32 16 L 43 32 L 57 22 L 54 44 Z" fill="#F2B705" stroke="#B38600" stroke-width="2.5" stroke-linejoin="round" /><rect x="10" y="48" width="44" height="6" rx="3" fill="#F2B705" stroke="#B38600" stroke-width="2" /></svg>',
                ],
                'sort' => 205,
            ],
            [
                'type' => 'king',
                'key' => 'king-crown',
                'name' => 'Coroa dourada',
                'description' => 'A coroa clássica das damas.',
                'price' => 100,
                'config' => [
                    'asset' => 'crown',
                ],
                'sort' => 210,
            ],
            [
                'type' => 'king',
                'key' => 'king-diamond',
                'name' => 'Diamante',
                'description' => 'Um diamante brilhante para as damas.',
                'price' => 100,
                'config' => [
                    'asset' => 'diamond',
                ],
                'sort' => 220,
            ],
            [
                'type' => 'king',
                'key' => 'king-flame',
                'name' => 'Chama',
                'description' => 'Uma chama intensa marca as damas.',
                'price' => 120,
                'config' => [
                    'asset' => 'flame',
                ],
                'sort' => 230,
            ],
            [
                'type' => 'king',
                'key' => 'king-rosacea',
                'name' => 'Rosa',
                'description' => 'Uma rosa delicada para um toque distinto.',
                'price' => 130,
                'config' => [
                    'asset' => 'rosacea',
                ],
                'sort' => 240,
            ],
            [
                'type' => 'king',
                'key' => 'king-royal',
                'name' => 'Coroa real',
                'description' => 'Uma coroa ornamentada de inspiração real.',
                'price' => 150,
                'config' => [
                    'asset' => 'royal',
                ],
                'sort' => 250,
            ],
            [
                'type' => 'king',
                'key' => 'king-wings',
                'name' => 'Asas',
                'description' => 'Asas abertas para damas que dominam o tabuleiro.',
                'price' => 180,
                'config' => [
                    'asset' => 'wings',
                ],
                'sort' => 260,
            ],
            [
                'type' => 'king',
                'key' => 'king-holy',
                'name' => 'Auréola',
                'description' => 'Uma auréola luminosa para as damas.',
                'price' => 200,
                'config' => [
                    'asset' => 'holy',
                ],
                'sort' => 270,
            ],
            [
                'type' => 'king',
                'key' => 'king-cyberpunk',
                'name' => 'Núcleo cyberpunk',
                'description' => 'Um núcleo de néon para um visual futurista.',
                'price' => 220,
                'config' => [
                    'asset' => 'cyberpunk',
                ],
                'sort' => 280,
            ],
        ];

        foreach ($items as $item) {
            ShopItem::query()->updateOrCreate(
                ['key' => $item['key']],
                [
                    ...$item,
                    'active' => true,
                ],
            );
        }

        // Hide entries that are not part of the current catalogue so they no
        // longer appear in the shop.
        ShopItem::query()
            ->whereIn('type', ['pieces', 'king'])
            ->whereNotIn('key', array_column($items, 'key'))
            ->update(['active' => false]);
    }
}
