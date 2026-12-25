<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        if (!$user->hasRole('ADMIN')) {
            abort_unless($user->client_id && (!$this->has('client_id') ||
                (string) $this->input('client_id') === (string) $user->client_id), 403);
            $this->merge(['client_id' => $user->client_id]);
        }
    }

    public function rules(): array
    {
        return [
            'client_id' => 'required|integer|exists:clients,id',
            'items' => 'required|array|min:1|max:100',
            'items.*' => 'required|array:product_id,quantity',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:2147483647',
        ];
    }
}
