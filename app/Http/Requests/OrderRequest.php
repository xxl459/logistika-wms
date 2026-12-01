<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['store_name' => 'required|string|max:255', 'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'required|integer|exists:products,id|distinct', 'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999999.999', 'regex:/^\d+(?:\.\d{1,3})?$/D']];
    }
}
