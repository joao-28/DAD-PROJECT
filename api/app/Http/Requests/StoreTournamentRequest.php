<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'unique:tournaments,name'],
            'description' => ['nullable', 'string', 'max:2000'],
            'format' => ['required', Rule::in(['single_elimination', 'arena'])],
            'time_control' => ['required', Rule::in(['blitz', 'rapid', 'classical'])],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'min_rating' => ['nullable', 'integer', 'min:0', 'max:4000'],
            'max_rating' => ['nullable', 'integer', 'min:0', 'max:4000'],
            'entry_fee' => ['required', 'integer', 'min:0', 'max:1000000'],
            'max_players' => ['required', 'integer', 'min:4', 'max:64'],
            'status' => ['sometimes', Rule::in(['draft', 'registration'])],
            'starts_at' => ['required', 'date', 'after:now'],
            'payout_scheme' => ['required', 'array', 'min:1'],
            'payout_scheme.*' => ['numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $format = $this->input('format');
                $maxPlayers = $this->input('max_players');

                if ($format === 'arena' && $this->input('duration_minutes') === null) {
                    $validator->errors()->add('duration_minutes', 'A duração é obrigatória para torneios arena.');
                }

                $allowedSizes = match ($format) {
                    'arena' => [4, 8, 16, 32, 64],
                    'single_elimination' => [4, 8, 16],
                    default => [],
                };

                if (
                    $allowedSizes !== []
                    && $maxPlayers !== null
                    && ! in_array((int) $maxPlayers, $allowedSizes, true)
                ) {
                    $validator->errors()->add(
                        'max_players',
                        'O número de jogadores não é compatível com o formato escolhido.',
                    );
                }

                if (! $validator->errors()->has('payout_scheme')) {
                    $payoutScheme = $this->input('payout_scheme');

                    if (is_array($payoutScheme)) {
                        if (abs(array_sum($payoutScheme) - 100) > 0.01) {
                            $validator->errors()->add('payout_scheme', 'The payout scheme must add up to 100%.');
                        }

                        if ($maxPlayers !== null && count($payoutScheme) > (int) $maxPlayers) {
                            $validator->errors()->add(
                                'payout_scheme',
                                'O esquema de prémios não pode ter mais posições do que jogadores.',
                            );
                        }
                    }
                }

                $minRating = $this->input('min_rating');
                $maxRating = $this->input('max_rating');

                if ($minRating !== null && $maxRating !== null && (int) $minRating > (int) $maxRating) {
                    $validator->errors()->add('min_rating', 'The minimum rating cannot be greater than the maximum rating.');
                }
            },
        ];
    }
}
