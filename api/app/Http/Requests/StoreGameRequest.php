<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'opponent_id' => [
                'required',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ((int) $value === (int) $this->user()?->id) {
                        $fail('A player cannot challenge themselves.');
                    }
                },
            ],
            'time_control' => ['required', Rule::in(['blitz', 'rapid', 'classical'])],
            'preferred_color' => ['sometimes', Rule::in(['white', 'black', 'random'])],
            'is_rated' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'tournament_id' => ['nullable', 'integer', 'exists:tournaments,id'],
        ];
    }
}
