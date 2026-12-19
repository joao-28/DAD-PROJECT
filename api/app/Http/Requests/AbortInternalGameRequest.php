<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Payload sent by the WebSocket service when a game is aborted before it can
 * be settled normally (for example, the first-move window expired).
 */
class AbortInternalGameRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:64'],
            'finished_at' => ['nullable', 'date'],
        ];
    }
}
