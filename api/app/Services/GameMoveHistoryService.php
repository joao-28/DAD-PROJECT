<?php

namespace App\Services;

use App\Models\Game;
use Illuminate\Validation\ValidationException;

class GameMoveHistoryService
{
    /**
     * @param  array<int, array<string, mixed>>  $history
     */
    public function store(Game $game, array $history): void
    {
        $existing = $game->moves()->get()->keyBy('number');

        if ($existing->count() > count($history)) {
            throw ValidationException::withMessages([
                'moves' => ['The stored history cannot be shortened.'],
            ]);
        }

        foreach ($history as $record) {
            $number = (int) $record['number'];

            $attributes = [
                'player_id' => (int) (
                    $record['color'] === 'white'
                        ? $game->white_player_id
                        : $game->black_player_id
                ),
                'from_square' => $this->squareName($record['from']),
                'to_square' => $this->squareName($record['to']),
                'path' => array_map(
                    $this->normalizeSquare(...),
                    $record['path'],
                ),
                'captured_squares' => array_map(
                    $this->normalizeSquare(...),
                    $record['captured'],
                ),
                'is_promotion' => (bool) $record['promoted'],
            ];

            $stored = $existing->get($number);

            if ($stored !== null) {
                $same = (int) $stored->player_id === $attributes['player_id']
                    && $stored->from_square === $attributes['from_square']
                    && $stored->to_square === $attributes['to_square']
                    && $stored->path == $attributes['path']
                    && ($stored->captured_squares ?? []) == $attributes['captured_squares']
                    && (bool) $stored->is_promotion === $attributes['is_promotion'];

                if (! $same) {
                    throw ValidationException::withMessages([
                        'moves' => ["Move $number conflicts with the stored history."],
                    ]);
                }

                continue;
            }

            $game->moves()->create([
                'number' => $number,
                ...$attributes,
            ]);
        }
    }

    /**
     * @param  array{row: int|string, col: int|string}  $square
     * @return array{row: int, col: int}
     */
    private function normalizeSquare(array $square): array
    {
        return [
            'row' => (int) $square['row'],
            'col' => (int) $square['col'],
        ];
    }

    /**
     * @param  array{row: int|string, col: int|string}  $square
     */
    private function squareName(array $square): string
    {
        return chr(ord('a') + (int) $square['col'])
            .(8 - (int) $square['row']);
    }
}
