<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTournamentRequest extends FormRequest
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
            'name' => [
                'sometimes',
                'string',
                'max:120',
                Rule::unique('tournaments', 'name')->ignore($this->route('tournament')),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'format' => ['sometimes', Rule::in(['single_elimination', 'round_robin', 'groups_playoff', 'arena'])],
            'time_control' => ['sometimes', Rule::in(['blitz', 'rapid', 'classical'])],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:1440'],
            'min_rating' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:4000'],
            'max_rating' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:4000'],
            'entry_fee' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'max_players' => ['sometimes', 'integer', 'min:2', 'max:64'],
            'status' => ['sometimes', Rule::in(['draft', 'registration', 'running', 'finished', 'cancelled'])],
            'starts_at' => ['sometimes', 'date', 'after:now'],
            'payout_scheme' => ['sometimes', 'array', 'min:1'],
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
                if (! $validator->errors()->has('payout_scheme')) {
                    $payoutScheme = $this->input('payout_scheme');

                    if (is_array($payoutScheme) && abs(array_sum($payoutScheme) - 100) > 0.01) {
                        $validator->errors()->add('payout_scheme', 'The payout scheme must add up to 100%.');
                    }
                }

                $tournament = $this->route('tournament');
                $minRating = $this->input('min_rating', is_object($tournament) ? $tournament->min_rating : null);
                $maxRating = $this->input('max_rating', is_object($tournament) ? $tournament->max_rating : null);

                if ($minRating !== null && $maxRating !== null && (int) $minRating > (int) $maxRating) {
                    $validator->errors()->add('min_rating', 'The minimum rating cannot be greater than the maximum rating.');
                }

                $format = $this->input('format', is_object($tournament) ? $tournament->format : null);
                $duration = $this->input('duration_minutes', is_object($tournament) ? $tournament->duration_minutes : null);

                if ($format === 'arena' && $duration === null) {
                    $validator->errors()->add('duration_minutes', 'A duração é obrigatória para torneios arena.');
                }
            },
        ];
    }
}
