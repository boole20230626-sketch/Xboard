<?php

namespace App\Http\Requests\Client;

class ClientBindEmailRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'email' => 'required|email:strict|max:191',
            'email_code' => 'required|string|min:4|max:8',
        ];
    }
}
