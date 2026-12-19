<?php

namespace App\Http\Requests;

use App\Models\Tournament;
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
            'format' => ['sometimes', Rule::in(['single_elimination', 'arena'])],
            'time_control' => ['sometimes', Rule::in(['blitz', 'rapid', 'classical'])],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:1440'],
            'min_rating' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:4000'],
            'max_rating' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:4000'],
            'entry_fee' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'max_players' => ['sometimes', 'integer', 'min:4', 'max:64'],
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
                $tournament = $this->route('tournament');

                if (! $tournament instanceof Tournament) {
                    $tournament = Tournament::query()->find($tournament);
                }

                if ($tournament === null) {
                    return;
                }

                if ($this->has('status') && $this->input('status') !== $tournament->status) {
                    $validator->errors()->add(
                        'status',
                        'O estado do torneio não pode ser alterado manualmente.',
                    );
                }

                $lockedStatuses = ['running', 'finished', 'cancelled'];

                if (in_array($tournament->status, $lockedStatuses, true)) {
                    $structuralFields = [
                        'format',
                        'time_control',
                        'duration_minutes',
                        'min_rating',
                        'max_rating',
                        'entry_fee',
                        'max_players',
                        'starts_at',
                        'payout_scheme',
                    ];

                    foreach ($structuralFields as $field) {
                        if ($this->has($field)) {
                            $validator->errors()->add(
                                $field,
                                'Este campo não pode ser alterado neste estado do torneio.',
                            );
                        }
                    }

                    return;
                }

                $participantsCount = $tournament->participants()->count();
                $format = $this->input('format', $tournament->format);

                if ($participantsCount > 0) {
                    if ($this->has('format') && $this->input('format') !== $tournament->format) {
                        $validator->errors()->add(
                            'format',
                            'O formato não pode ser alterado depois de existirem inscrições.',
                        );
                    }

                    if ($this->has('time_control') && $this->input('time_control') !== $tournament->time_control) {
                        $validator->errors()->add(
                            'time_control',
                            'O ritmo não pode ser alterado depois de existirem inscrições.',
                        );
                    }
                }

                $maxPlayers = (int) $this->input('max_players', $tournament->max_players);
                $allowedSizes = match ($format) {
                    'arena' => [4, 8, 16, 32, 64],
                    'single_elimination' => [4, 8, 16],
                    default => [],
                };

                if (
                    $allowedSizes !== []
                    && ($this->has('max_players') || $this->has('format'))
                    && ! in_array($maxPlayers, $allowedSizes, true)
                ) {
                    $validator->errors()->add(
                        'max_players',
                        'O número de jogadores não é compatível com o formato escolhido.',
                    );
                }

                if (($this->has('max_players') || $this->has('format')) && $maxPlayers < $participantsCount) {
                    $validator->errors()->add(
                        'max_players',
                        'O número máximo de jogadores não pode ser inferior ao número de inscritos.',
                    );
                }

                $duration = $this->input('duration_minutes', $tournament->duration_minutes);

                if ($format === 'arena' && $duration === null) {
                    $validator->errors()->add('duration_minutes', 'A duração é obrigatória para torneios arena.');
                }

                if (! $validator->errors()->has('payout_scheme')) {
                    $payoutScheme = $this->input('payout_scheme');

                    if (is_array($payoutScheme)) {
                        if (abs(array_sum($payoutScheme) - 100) > 0.01) {
                            $validator->errors()->add('payout_scheme', 'The payout scheme must add up to 100%.');
                        }

                        if (count($payoutScheme) > $maxPlayers) {
                            $validator->errors()->add(
                                'payout_scheme',
                                'O esquema de prémios não pode ter mais posições do que jogadores.',
                            );
                        }
                    } elseif (
                        is_array($tournament->payout_scheme)
                        && count($tournament->payout_scheme) > $maxPlayers
                    ) {
                        $validator->errors()->add(
                            'payout_scheme',
                            'O esquema de prémios não pode ter mais posições do que jogadores.',
                        );
                    }
                }

                $minRating = $this->input('min_rating', $tournament->min_rating);
                $maxRating = $this->input('max_rating', $tournament->max_rating);

                if ($minRating !== null && $maxRating !== null && (int) $minRating > (int) $maxRating) {
                    $validator->errors()->add('min_rating', 'The minimum rating cannot be greater than the maximum rating.');
                }
            },
        ];
    }
}
