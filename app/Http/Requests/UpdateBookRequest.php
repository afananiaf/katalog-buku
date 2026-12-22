<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'external_id' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('books', 'external_id')->ignore($this->route('book')),
            ],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'author_name' => ['nullable', 'string', 'max:255'],
            'first_publish_year' => ['nullable', 'integer', 'between:1,9999'],
        ];
    }
}
