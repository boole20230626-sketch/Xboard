<?php

namespace App\Http\Requests\Client;

class ClientCheckoutOrderRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'payment_method' => 'required|string|max:64',
            'return_url' => 'nullable|string|max:512',
            'stripe_token' => 'nullable|string|max:1024',
        ];
    }
}
