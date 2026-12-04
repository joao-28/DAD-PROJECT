<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A move is expressed as the origin and destination squares. Multi-jumps must
 * list every intermediate landing square in `path`, including the final
 * destination, so the rules engine can validate the full capture sequence.
 */
class MakeMoveRequest extends FormRequest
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
            'from' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'to' => ['required', 'string', 'different:from', 'regex:/^[a-h][1-8]$/'],
            'path' => ['sometimes', 'array', 'min:2'],
            'path.*' => ['string', 'regex:/^[a-h][1-8]$/'],
        ];
    }
}
