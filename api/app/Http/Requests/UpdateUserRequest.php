<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($this->id) //WARNING: this instead of $this->user()->id is used because the user is not authenticated when updating a user, so we cannot use $this->user()->id to get the authenticated user's id. Instead, we use $this->id to get the id of the user being updated from the route parameter.
            ],
            'password' => ['sometimes', 'string', 'min:3'],
        ];
    }
}
