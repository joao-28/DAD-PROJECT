<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payload sent by the WebSocket service when a game ends. The Node server is
 * the authoritative rules engine, so the result is trusted once the internal
 * token has been validated.
 */
class FinishGameRequest extends FormRequest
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
            'result' => ['required', Rule::in(['white', 'black', 'draw'])],
            'reason' => ['nullable', 'string', 'max:64'],
            'started_at' => ['nullable', 'date'],
        ];
    }
}
