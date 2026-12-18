<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A move reported by the WebSocket service after the Node engine has already
 * validated it. Laravel only stores it, so the live match stays authoritative
 * in Node while the database keeps a replayable history.
 */
class StoreInternalMoveRequest extends FormRequest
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
            'player_id' => ['required', 'integer', 'exists:users,id'],
            'number' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'to' => ['required', 'string', 'different:from', 'regex:/^[a-h][1-8]$/'],
            'path' => ['required', 'array', 'min:2'],
            'path.*.row' => ['required', 'integer', 'between:0,7'],
            'path.*.col' => ['required', 'integer', 'between:0,7'],
            'captured' => ['sometimes', 'array'],
            'captured.*.row' => ['required_with:captured', 'integer', 'between:0,7'],
            'captured.*.col' => ['required_with:captured', 'integer', 'between:0,7'],
            'is_promotion' => ['sometimes', 'boolean'],
        ];
    }
}
