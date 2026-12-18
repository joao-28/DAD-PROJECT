<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCardFaceRequest extends FormRequest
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
            'board_theme_id' => ['required', 'integer', 'exists:board_themes,id'],
            'face_image_url' => ['required', 'string', 'max:2048'],
            'role' => [
                'nullable',
                'string',
                Rule::in([
                    'light_square',
                    'dark_square',
                    'white_piece',
                    'black_piece',
                    'white_king',
                    'black_king',
                ]),
            ],
            'position' => ['nullable', 'integer', 'min:0', 'max:5'],
        ];
    }
}
