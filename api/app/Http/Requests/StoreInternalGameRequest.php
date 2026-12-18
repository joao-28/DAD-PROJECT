<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payload sent by the WebSocket service when two registered players start a
 * casual game. The Node server is authoritative for the match itself, but the
 * API is still the only writer to the database.
 */
class StoreInternalGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'white_player_id' => ['required', 'integer', 'exists:users,id'],
            'black_player_id' => [
                'required',
                'integer',
                'exists:users,id',
                'different:white_player_id',
            ],
            'time_control' => [
                'required',
                Rule::in(['none', 'blitz', 'rapid', 'classical']),
            ],
            'is_public' => ['sometimes', 'boolean'],
            'external_id' => ['sometimes', 'required', 'uuid'],
        ];
    }
}
