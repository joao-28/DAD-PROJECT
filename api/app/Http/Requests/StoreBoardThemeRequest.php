<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBoardThemeRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'faces' => ['sometimes', 'array', 'max:6'],
            'faces.*.role' => [
                'required_with:faces',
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
            'faces.*.image' => [
                'required_with:faces',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ];
    }
}
