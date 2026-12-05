<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class ProductAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required_without:name', 'nullable', 'integer', 'min:1'],
            'name' => ['required_without:product_id', 'nullable', 'string', 'min:2', 'max:255'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ];
    }
}
