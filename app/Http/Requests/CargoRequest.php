<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CargoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['supplier_name' => 'required|string|max:255', 'arrival_date' => 'required|date', 'pallet_count' => 'nullable|integer|min:0|max:1000000', 'drum_count' => 'nullable|integer|min:0|max:1000000', 'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'required|integer|exists:products,id', 'items.*.storage_location_id' => 'required|integer|exists:storage_locations,id', 'items.*.reference' => 'required|string|max:255|distinct', 'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999999.999', 'regex:/^\d+(?:\.\d{1,3})?$/D']];
    }
}
