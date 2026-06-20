<?php

namespace App\Http\Requests\Client;

class ClientSetPasswordRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'password' => 'required|string|min:8|max:64|confirmed',
            'email_code' => 'nullable|string|min:4|max:8',
        ];
    }
}
