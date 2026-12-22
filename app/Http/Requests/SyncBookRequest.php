<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['nullable', 'integer', 'between:1,50'],
            'mode' => ['nullable', 'string', 'in:sync,async'],
            'as_of' => ['nullable', 'date'],
        ];
    }
}
